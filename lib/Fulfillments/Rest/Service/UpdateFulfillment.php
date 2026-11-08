<?php

namespace Siren\Fulfillments\Rest\Service;

use Siren\Vendor\PHPNomad\Auth\Enums\ActionTypes;
use Siren\Vendor\PHPNomad\Auth\Interfaces\CurrentContextResolverStrategy;
use Siren\Vendor\PHPNomad\Auth\Services\AuthPolicyEvaluatorService;
use Siren\Vendor\PHPNomad\Auth\Traits\CanCreateAuthMiddlewareFromCurrentContext;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Http\Enums\Method;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Http\Interfaces\Response;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Rest\Enums\BasicTypes;
use Siren\Vendor\PHPNomad\Rest\Factories\ValidationSet;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Controller;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasInterceptors;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasMiddleware;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasValidations;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Middleware;
use Siren\Vendor\PHPNomad\Framework\Middlewares\RecordExistsMiddleware;
use Siren\Vendor\PHPNomad\Rest\Middleware\ValidationMiddleware;
use Siren\Vendor\PHPNomad\Framework\Traits\UpdateController;
use Siren\Vendor\PHPNomad\Rest\Validations\IsAny;
use Siren\Vendor\PHPNomad\Rest\Validations\IsType;
use Siren\Vendor\PHPNomad\Rest\Interceptors\EventInterceptor;
use Siren\Fulfillments\Core\Datastores\Fulfillment\Interfaces\FulfillmentDatastore;
use Siren\Fulfillments\Core\Events\FulfillmentStatusChanged;
use Siren\Fulfillments\Core\Models\Adapters\FulfillmentAdapter;
use Siren\Fulfillments\Core\Models\Builder\FulfillmentBuilder;
use Siren\Fulfillments\Core\Models\Fulfillment;
use Siren\Fulfillments\Rest\Service\Providers\FulfillmentsServiceConfigurationProvider;
use Siren\Fulfillments\Service\Rest\Events\FulfillmentActionEvent;
use Siren\Fulfillments\Rest\Service\Services\FulfillmentFromRequestService;
use Siren\Core\Service\Interceptors\ResponseNormalizerInterceptor;
use Siren\Core\Core\Services\CurrentMemberId;
use Siren\Opportunities\Service\Interceptors\OpportunityIdResponseInterceptor;

/**
 * PUT endpoint for updating a fulfillment.
 *
 * Endpoint: PUT /fulfillments/{id}
 *
 * Request body:
 * - status: Fulfillment status (pending, processing, complete, failed)
 *
 * Examples:
 * - PUT /fulfillments/1 {"status": "processing"}
 */
class UpdateFulfillment implements Controller, HasMiddleware, HasValidations, HasInterceptors
{
    use UpdateController;
    use CanCreateAuthMiddlewareFromCurrentContext;

    /** The fulfillment's status before this request's update, when it could be read. */
    protected ?string $previousStatus = null;

    protected FulfillmentsServiceConfigurationProvider $config;
    protected CurrentContextResolverStrategy $currentContextResolver;
    protected FulfillmentFromRequestService $fromRequestService;
    protected EventStrategy $event;
    protected ResponseNormalizerInterceptor $responseNormalizerInterceptor;
    protected OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor;

    public function __construct(
        Response                                 $response,
        FulfillmentsServiceConfigurationProvider $config,
        FulfillmentDatastore                     $datastore,
        FulfillmentAdapter                       $adapter,
        FulfillmentFromRequestService            $fromRequestService,
        LoggerStrategy                           $logger,
        EventStrategy                            $event,
        AuthPolicyEvaluatorService               $authPolicyEvaluatorService,
        CurrentContextResolverStrategy           $currentContextResolverStrategy,
        ResponseNormalizerInterceptor $responseNormalizerInterceptor,
        OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor,
        protected ?CurrentMemberId $member = null
    ) {
        $this->authPolicyEvaluatorService = $authPolicyEvaluatorService;
        $this->event = $event;
        $this->response = $response;
        $this->config = $config;
        $this->datastore = $datastore;
        $this->adapter = $adapter;
        $this->fromRequestService = $fromRequestService;
        $this->logger = $logger;
        $this->currentContextResolver = $currentContextResolverStrategy;
        $this->responseNormalizerInterceptor = $responseNormalizerInterceptor;
        $this->opportunityIdResponseInterceptor = $opportunityIdResponseInterceptor;
    }

    /**
     * @inheritDoc
     */
    protected function buildAttributes(Request $request): array
    {
        return $this->fromRequestService->getFulfillmentAttributes($request);
    }

    /**
     * @inheritDoc
     */
    public function getMethod(): string
    {
        return Method::Put;
    }

    /**
     * @inheritDoc
     */
    public function getEndpoint(): string
    {
        return $this->config->getEndpointBase() . '/{id}';
    }

    /**
     * @inheritDoc
     */
    public function getMiddleware(Request $request): array
    {
        return [
            $this->createAuthMiddlewareFromCurrentContext(ActionTypes::Update, Fulfillment::class),
            new RecordExistsMiddleware($this->datastore, 'id'),
            $this->rememberPreviousStatus(),
            new ValidationMiddleware($this),
        ];
    }

    /**
     * Reads the fulfillment the request names.
     *
     * @param mixed $id
     * @return mixed The fulfillment, as the datastore returns it.
     * @throws RecordNotFoundException
     * @throws DatastoreErrorException
     */
    protected function findFulfillment($id): mixed
    {
        return $this->datastore->find($id);
    }

    /**
     * Notes the fulfillment's status before the update writes, so the
     * status-change event can say what it changed from.
     */
    protected function rememberPreviousStatus(): Middleware
    {
        $read = function (int $id): ?string {
            try {
                $fulfillment = $this->findFulfillment($id);

                return $fulfillment instanceof Fulfillment ? $fulfillment->getStatus() : null;
            } catch (RecordNotFoundException | DatastoreErrorException $e) {
                // The status change then reads without a "from".
                return null;
            }
        };

        return new class($read, function (?string $status): void {
            $this->previousStatus = $status;
        }) implements Middleware {
            /** @var callable(int): ?string */
            private $read;

            /** @var callable(?string): void */
            private $remember;

            public function __construct(callable $read, callable $remember)
            {
                $this->read = $read;
                $this->remember = $remember;
            }

            public function process(Request $request): void
            {
                ($this->remember)(($this->read)((int) $request->getParam('id')));
            }
        };
    }

    /**
     * @inheritDoc
     */
    public function getInterceptors(Request $request, Response $response): array
    {
        return [
            new EventInterceptor(function () use ($request) {
                $fulfillment = $this->findFulfillment($request->getParam('id'));
                return new FulfillmentStatusChanged(
                    $fulfillment,
                    $request->getParam('status') ?? $fulfillment->getStatus(),
                    $this->previousStatus,
                    $this->member?->get()
                );
            }, $this->event), $this->responseNormalizerInterceptor, $this->opportunityIdResponseInterceptor,
        ];
    }

    /**
     * Returns validation rules for the UpdateFulfillment endpoint.
     *
     * @return array<string, ValidationSet> Validation sets keyed by parameter name
     */
    public function getValidations(): array
    {
        return [
            'id' => (new ValidationSet())->setRequired()
                ->addValidation(fn() => new IsType(BasicTypes::Integer)),
            'status' => (new ValidationSet())
                ->addValidation(fn() => new IsAny(['pending', 'processing', 'complete', 'failed'])),
        ];
    }
}
