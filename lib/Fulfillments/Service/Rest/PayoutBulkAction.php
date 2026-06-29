<?php

namespace Siren\Fulfillments\Service\Rest;

use DateTime;
use Siren\Vendor\PHPNomad\Auth\Enums\ActionTypes;
use Siren\Vendor\PHPNomad\Auth\Interfaces\CurrentContextResolverStrategy;
use Siren\Vendor\PHPNomad\Auth\Services\AuthPolicyEvaluatorService;
use Siren\Vendor\PHPNomad\Auth\Traits\CanCreateAuthMiddlewareFromCurrentContext;
use Siren\Vendor\PHPNomad\Database\Services\DateFormatterService;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Http\Enums\Method;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Http\Interfaces\Response;
use Siren\Vendor\PHPNomad\Rest\Enums\BasicTypes;
use Siren\Vendor\PHPNomad\Rest\Factories\ValidationSet;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Controller;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasMiddleware;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasValidations;
use Siren\Vendor\PHPNomad\Rest\Middleware\ValidationMiddleware;
use Siren\Vendor\PHPNomad\Rest\Validations\IsAny;
use Siren\Vendor\PHPNomad\Rest\Validations\IsType;
use Siren\Fulfillments\Core\Datastores\Payout\Interfaces\PayoutDatastore;
use Siren\Fulfillments\Core\Events\PayoutPaid;
use Siren\Fulfillments\Core\Models\Payout;
use Siren\Fulfillments\Service\Providers\PayoutsServiceConfigurationProvider;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasInterceptors;
use Siren\Core\Service\Interceptors\ResponseNormalizerInterceptor;
use Siren\Opportunities\Service\Interceptors\OpportunityIdResponseInterceptor;

/**
 * POST endpoint for performing bulk actions on payouts.
 *
 * Endpoint: POST /payouts/bulk
 *
 * Request body:
 * - action: The action to perform (markPaid, markUnpaid)
 * - ids: Array of payout IDs to act upon
 *
 * Actions:
 * - markPaid: Set status to 'paid' and set datePaid to current timestamp
 * - markUnpaid: Set status to 'unpaid' and clear datePaid
 *
 * Response:
 * - success: boolean
 * - affected: number of records affected
 *
 * Examples:
 * - POST /payouts/bulk {"action": "markPaid", "ids": [1, 2, 3]}
 */
class PayoutBulkAction implements Controller, HasMiddleware, HasValidations, HasInterceptors
{
    use CanCreateAuthMiddlewareFromCurrentContext;

    protected PayoutsServiceConfigurationProvider $config;
    protected CurrentContextResolverStrategy $currentContextResolver;
    protected PayoutDatastore $datastore;
    protected DateFormatterService $dateFormatterService;
    protected EventStrategy $event;
    protected Response $response;
    protected ResponseNormalizerInterceptor $responseNormalizerInterceptor;
    protected OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor;

    public function __construct(
        Response                              $response,
        PayoutsServiceConfigurationProvider   $config,
        PayoutDatastore                       $datastore,
        DateFormatterService                  $dateFormatterService,
        EventStrategy                         $event,
        AuthPolicyEvaluatorService            $authPolicyEvaluatorService,
        CurrentContextResolverStrategy        $currentContextResolverStrategy,
        ResponseNormalizerInterceptor $responseNormalizerInterceptor,
        OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor
    ) {
        $this->authPolicyEvaluatorService = $authPolicyEvaluatorService;
        $this->response = $response;
        $this->config = $config;
        $this->datastore = $datastore;
        $this->dateFormatterService = $dateFormatterService;
        $this->event = $event;
        $this->currentContextResolver = $currentContextResolverStrategy;
        $this->responseNormalizerInterceptor = $responseNormalizerInterceptor;
        $this->opportunityIdResponseInterceptor = $opportunityIdResponseInterceptor;
    }

    /**
     * Performs the bulk action on the specified payouts.
     *
     * @param Request $request The HTTP request containing action and ids
     * @return Response Response with success status and affected count
     */
    public function getResponse(Request $request): Response
    {
        $action = $request->getParam('action');
        $ids = $request->getParam('ids');
        $affected = 0;

        foreach ($ids as $id) {
            try {
                /** @var Payout $payout */
                $payout = $this->datastore->find((int) $id);

                if ($action === 'markPaid' && $payout->getStatus() !== 'paid') {
                    $this->datastore->update((int) $id, [
                        'status' => 'paid',
                        'datePaid' => $this->dateFormatterService->getDateStringOrNull(new DateTime()),
                    ]);
                    $this->event->broadcast(new PayoutPaid($payout));
                    $affected++;
                } elseif ($action === 'markUnpaid' && $payout->getStatus() !== 'unpaid') {
                    $this->datastore->update((int) $id, [
                        'status' => 'unpaid',
                        'datePaid' => null,
                    ]);
                    $affected++;
                }
            } catch (RecordNotFoundException $e) {
                // Skip non-existent records
            } catch (DatastoreErrorException $e) {
                // Skip records that can't be updated
            }
        }

        $this->response->setJson(['success' => true, 'affected' => $affected])->setStatus(200);

        return $this->response;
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
        return $this->config->getEndpointBase() . '/bulk';
    }

    /**
     * @inheritDoc
     */
    public function getMiddleware(Request $request): array
    {
        return [
            $this->createAuthMiddlewareFromCurrentContext(ActionTypes::Update, Payout::class),
            new ValidationMiddleware($this),
        ];
    }

    /**
     * Returns validation rules for the PayoutBulkAction endpoint.
     *
     * @return array<string, ValidationSet> Validation sets keyed by parameter name
     */
    public function getValidations(): array
    {
        return [
            'action' => (new ValidationSet())->setRequired()
                ->addValidation(fn() => new IsAny(['markPaid', 'markUnpaid'])),
            'ids' => (new ValidationSet())->setRequired()
                ->addValidation(fn() => new IsType(BasicTypes::Array)),
        ];
    }
    public function getInterceptors(Request $request, Response $response): array
    {
        return [$this->responseNormalizerInterceptor, $this->opportunityIdResponseInterceptor];
    }
}
