<?php

namespace Siren\Fulfillments\Rest\Service;

use Siren\Fulfillments\Core\Models\PayoutActor;
use Siren\Fulfillments\Core\Services\NotPaidUntilActive;
use Siren\Notes\Service\Support\ActingMember;
use Siren\Obligations\Core\Datastores\Obligation\Interfaces\ObligationDatastore;
use Siren\Core\Service\Middlewares\ReferencedRecordsMiddlewareFactory;
use Siren\Vendor\PHPNomad\Auth\Enums\ActionTypes;
use Siren\Vendor\PHPNomad\Auth\Interfaces\CurrentContextResolverStrategy;
use Siren\Vendor\PHPNomad\Auth\Services\AuthPolicyEvaluatorService;
use Siren\Vendor\PHPNomad\Auth\Traits\CanCreateAuthMiddlewareFromCurrentContext;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Http\Enums\Method;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Http\Interfaces\Response;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Rest\Enums\BasicTypes;
use Siren\Vendor\PHPNomad\Rest\Factories\ValidationSet;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Controller;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasMiddleware;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasValidations;
use Siren\Vendor\PHPNomad\Rest\Middleware\ValidationMiddleware;
use Siren\Vendor\PHPNomad\Rest\Validations\IsType;
use Siren\Fulfillments\Core\Interfaces\FulfillmentGenerationService;
use Siren\Fulfillments\Core\Models\Adapters\FulfillmentAdapter;
use Siren\Fulfillments\Core\Models\Fulfillment;
use Siren\Fulfillments\Rest\Service\Providers\FulfillmentsServiceConfigurationProvider;
use Siren\Fulfillments\Rest\Service\Middlewares\RefuseTrashedCollaboratorSelectionMiddleware;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasInterceptors;
use Siren\Core\Service\Interceptors\ResponseNormalizerInterceptor;
use Siren\Opportunities\Service\Interceptors\OpportunityIdResponseInterceptor;

/**
 * POST endpoint for generating fulfillments from approved obligations.
 *
 * Endpoint: POST /fulfillments/generate
 *
 * Request body:
 * - obligationIds: Optional array of obligation IDs to process (if omitted, processes all approved)
 *
 * Response:
 * - success: boolean
 * - fulfillments: array of created fulfillment summaries
 * - notPaid: the approved rewards left for people on their way in, one entry
 *   for each person and currency, with the words a manager reads
 *   ({@see NotPaidUntilActive::among()}). They stay approved and are paid by
 *   the first run after the person is active.
 *
 * Examples:
 * - POST /fulfillments/generate {}
 * - POST /fulfillments/generate {"obligationIds": [1, 2, 3]}
 */
class GenerateFulfillments implements Controller, HasMiddleware, HasValidations, HasInterceptors
{
    use CanCreateAuthMiddlewareFromCurrentContext;

    protected FulfillmentsServiceConfigurationProvider $config;
    protected CurrentContextResolverStrategy $currentContextResolver;
    protected FulfillmentGenerationService $generationService;
    protected FulfillmentAdapter $adapter;
    protected Response $response;
    protected LoggerStrategy $logger;
    protected ResponseNormalizerInterceptor $responseNormalizerInterceptor;
    protected OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor;

    protected ReferencedRecordsMiddlewareFactory $references;
    protected ObligationDatastore $obligations;
    protected RefuseTrashedCollaboratorSelectionMiddleware $refuseTrashedSelection;

    public function __construct(
        Response                                 $response,
        FulfillmentsServiceConfigurationProvider $config,
        FulfillmentGenerationService             $generationService,
        FulfillmentAdapter                       $adapter,
        LoggerStrategy                           $logger,
        AuthPolicyEvaluatorService               $authPolicyEvaluatorService,
        CurrentContextResolverStrategy           $currentContextResolverStrategy,
        ResponseNormalizerInterceptor $responseNormalizerInterceptor,
        OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor,
        ReferencedRecordsMiddlewareFactory $references,
        ObligationDatastore $obligations,
        RefuseTrashedCollaboratorSelectionMiddleware $refuseTrashedSelection,
        protected ?ActingMember $member = null,
        protected ?NotPaidUntilActive $notPaidUntilActive = null
    ) {
        $this->refuseTrashedSelection = $refuseTrashedSelection;
        $this->references = $references;
        $this->obligations = $obligations;
        $this->authPolicyEvaluatorService = $authPolicyEvaluatorService;
        $this->response = $response;
        $this->config = $config;
        $this->generationService = $generationService;
        $this->adapter = $adapter;
        $this->logger = $logger;
        $this->currentContextResolver = $currentContextResolverStrategy;
        $this->responseNormalizerInterceptor = $responseNormalizerInterceptor;
        $this->opportunityIdResponseInterceptor = $opportunityIdResponseInterceptor;
    }

    /**
     * Generates fulfillments from approved obligations.
     *
     * @param Request $request The HTTP request containing optional obligationIds
     * @return Response Response with success status and created fulfillments
     */
    public function getResponse(Request $request): Response
    {
        try {
            $obligationIds = $request->getParam('obligationIds');

            /** @var Fulfillment[] $fulfillments */
            $fulfillments = $this->generationService->generate($obligationIds, PayoutActor::fromMember($this->member?->current()));

            $result = array_map(function (Fulfillment $fulfillment) {
                return $this->adapter->toArray($fulfillment);
            }, $fulfillments);

            $this->response->setJson([
                'success' => true,
                'fulfillments' => $result,
                'notPaid' => $this->notPaid(),
            ])->setStatus(200);
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
            $this->response->setError('Something went wrong when generating fulfillments.', 500);
        }

        return $this->response;
    }

    /**
     * The approved rewards this run left for people on their way in, and for
     * people turned away before they were ever active, from what the run
     * itself left out ({@see FulfillmentGenerationService::leftOut()}). Each
     * entry's message says which.
     *
     * @return list<array<string, mixed>>
     * @throws DatastoreErrorException
     */
    protected function notPaid(): array
    {
        if ($this->notPaidUntilActive === null) {
            return [];
        }

        $leftOut = $this->generationService->leftOut();

        return [...$this->notPaidUntilActive->among($leftOut), ...$this->notPaidUntilActive->turnedAwayAmong($leftOut)];
    }

    /**
     * @inheritDoc
     */
    public function getMethod(): string
    {
        return Method::Post;
    }

    /**
     * @inheritDoc
     */
    public function getEndpoint(): string
    {
        return $this->config->getEndpointBase() . '/generate';
    }

    /**
     * @inheritDoc
     */
    public function getMiddleware(Request $request): array
    {
        return [
            $this->createAuthMiddlewareFromCurrentContext(ActionTypes::Create, Fulfillment::class),
            new ValidationMiddleware($this),
            // Every record this request names must exist in the caller's scope.
            $this->references->forSubject(Fulfillment::class, [
                'obligationIds' => $this->obligations,
            ]),
            // A selection made up only of a trashed collaborator's obligations
            // creates nothing. Say why, before generation runs.
            $this->refuseTrashedSelection,
        ];
    }

    /**
     * Returns validation rules for the GenerateFulfillments endpoint.
     *
     * @return array<string, ValidationSet> Validation sets keyed by parameter name
     */
    public function getValidations(): array
    {
        return [
            'obligationIds' => (new ValidationSet())
                ->addValidation(fn() => new IsType(BasicTypes::Array)),
        ];
    }
    public function getInterceptors(Request $request, Response $response): array
    {
        return [$this->responseNormalizerInterceptor, $this->opportunityIdResponseInterceptor];
    }
}
