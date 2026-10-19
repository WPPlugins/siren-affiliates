<?php

namespace Siren\Fulfillments\Rest\Service;

use Siren\Core\Service\Middlewares\ReferencedRecordsMiddlewareFactory;
use Siren\Fulfillments\Core\Datastores\Payout\Interfaces\PayoutDatastore;
use Siren\Vendor\PHPNomad\Auth\Enums\ActionTypes;
use Siren\Vendor\PHPNomad\Auth\Interfaces\CurrentContextResolverStrategy;
use Siren\Vendor\PHPNomad\Auth\Services\AuthPolicyEvaluatorService;
use Siren\Vendor\PHPNomad\Auth\Traits\CanCreateAuthMiddlewareFromCurrentContext;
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
use Siren\Fulfillments\Core\Models\Payout;
use Siren\Fulfillments\Core\Services\PayoutBulkActionService;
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
    protected PayoutBulkActionService $bulkActionService;
    protected Response $response;
    protected ResponseNormalizerInterceptor $responseNormalizerInterceptor;
    protected OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor;

    protected ReferencedRecordsMiddlewareFactory $references;
    protected PayoutDatastore $bulkRecords;

    public function __construct(
        Response                              $response,
        PayoutsServiceConfigurationProvider   $config,
        PayoutBulkActionService               $bulkActionService,
        AuthPolicyEvaluatorService            $authPolicyEvaluatorService,
        CurrentContextResolverStrategy        $currentContextResolverStrategy,
        ResponseNormalizerInterceptor $responseNormalizerInterceptor,
        OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor,
        ReferencedRecordsMiddlewareFactory $references,
        PayoutDatastore $bulkRecords
    ) {
        $this->references = $references;
        $this->bulkRecords = $bulkRecords;
        $this->authPolicyEvaluatorService = $authPolicyEvaluatorService;
        $this->response = $response;
        $this->config = $config;
        $this->bulkActionService = $bulkActionService;
        $this->currentContextResolver = $currentContextResolverStrategy;
        $this->responseNormalizerInterceptor = $responseNormalizerInterceptor;
        $this->opportunityIdResponseInterceptor = $opportunityIdResponseInterceptor;
    }

    /**
     * Performs the bulk action on the specified payouts.
     *
     * The branching (markPaid stamps datePaid and broadcasts PayoutPaid; markUnpaid
     * clears datePaid), the per-record status guard, and the tolerant iterate loop
     * all live in {@see PayoutBulkActionService}. This controller only reads the
     * validated params, makes the one call, and builds the response envelope.
     *
     * @param Request $request The HTTP request containing action and ids
     * @return Response Response with success status and affected count
     */
    public function getResponse(Request $request): Response
    {
        $affected = $this->bulkActionService->apply(
            (string) $request->getParam('action'),
            $request->getParam('ids') ?? []
        );

        $body = ['success' => true, 'affected' => $affected];
        $held = $this->bulkActionService->skippedHeld();

        if ($held !== []) {
            $body['held'] = $held;
            $body['heldReason'] = 'These payouts came with a store\'s migration and wait for an org admin to approve that store\'s imported store credit under Connected sites, so they were not marked paid.';
        }

        $this->response->setJson($body)->setStatus(200);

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
            // Caps the list, and keeps only ids that exist in the caller's scope.
            $this->references->forBulkIds($this->bulkRecords),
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
