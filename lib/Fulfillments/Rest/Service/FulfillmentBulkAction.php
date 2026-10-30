<?php

namespace Siren\Fulfillments\Rest\Service;

use Siren\Core\Core\Exceptions\DeletionBlockedException;
use Siren\Core\Service\Middlewares\ReferencedRecordsMiddlewareFactory;
use Siren\Fulfillments\Core\Datastores\Fulfillment\Interfaces\FulfillmentDatastore;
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
use Siren\Fulfillments\Core\Models\Fulfillment;
use Siren\Fulfillments\Core\Services\FulfillmentBulkActionService;
use Siren\Fulfillments\Rest\Service\Providers\FulfillmentsServiceConfigurationProvider;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasInterceptors;
use Siren\Core\Service\Interceptors\ResponseNormalizerInterceptor;
use Siren\Opportunities\Service\Interceptors\OpportunityIdResponseInterceptor;

/**
 * POST endpoint for performing bulk actions on fulfillments.
 *
 * Endpoint: POST /fulfillments/bulk
 *
 * Request body:
 * - action: The action to perform (process, complete, fail, delete)
 * - ids: Array of fulfillment IDs to act upon
 *
 * Actions:
 * - process: Set status to 'processing' (from pending only)
 * - complete: Set status to 'complete' (from processing only)
 * - fail: Set status to 'failed' (from pending or processing)
 * - delete: Permanently remove fulfillments
 *
 * Response:
 * - success: boolean
 * - affected: number of records affected
 *
 * Examples:
 * - POST /fulfillments/bulk {"action": "process", "ids": [1, 2, 3]}
 */
class FulfillmentBulkAction implements Controller, HasMiddleware, HasValidations, HasInterceptors
{
    use CanCreateAuthMiddlewareFromCurrentContext;

    private const ACTION_AUTH_MAP = [
        'process' => ActionTypes::Update,
        'complete' => ActionTypes::Update,
        'fail' => ActionTypes::Update,
        'delete' => ActionTypes::Delete,
    ];

    protected FulfillmentsServiceConfigurationProvider $config;
    protected CurrentContextResolverStrategy $currentContextResolver;
    protected FulfillmentBulkActionService $bulkActionService;
    protected Response $response;
    protected ResponseNormalizerInterceptor $responseNormalizerInterceptor;
    protected OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor;

    protected ReferencedRecordsMiddlewareFactory $references;
    protected FulfillmentDatastore $bulkRecords;

    public function __construct(
        Response                                 $response,
        FulfillmentsServiceConfigurationProvider $config,
        FulfillmentBulkActionService             $bulkActionService,
        AuthPolicyEvaluatorService               $authPolicyEvaluatorService,
        CurrentContextResolverStrategy           $currentContextResolverStrategy,
        ResponseNormalizerInterceptor $responseNormalizerInterceptor,
        OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor,
        ReferencedRecordsMiddlewareFactory $references,
        FulfillmentDatastore $bulkRecords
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
     * Performs the bulk action on the specified fulfillments.
     *
     * The branching (delete vs. status change) and the state-machine gate that
     * skips records which cannot make the requested transition are owned by
     * {@see FulfillmentBulkActionService}. This controller only reads the params,
     * delegates, and shapes the response.
     *
     * @param Request $request The HTTP request containing action and ids
     * @return Response Response with success status and affected count
     */
    public function getResponse(Request $request): Response
    {
        try {
            $affected = $this->bulkActionService->apply(
                (string) $request->getParam('action'),
                $request->getParam('ids') ?? []
            );
        } catch (DeletionBlockedException $e) {
            // Nothing was deleted. The message says which fulfillment is in the way.
            $this->response->setError($e->getMessage(), 409);

            return $this->response;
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
        $action = $request->getParam('action') ?? 'process';
        $authType = self::ACTION_AUTH_MAP[$action] ?? ActionTypes::Update;

        return [
            $this->createAuthMiddlewareFromCurrentContext($authType, Fulfillment::class),
            new ValidationMiddleware($this),
            // Caps the list, and keeps only ids that exist in the caller's scope.
            $this->references->forBulkIds($this->bulkRecords),
        ];
    }

    /**
     * Returns validation rules for the FulfillmentBulkAction endpoint.
     *
     * @return array<string, ValidationSet> Validation sets keyed by parameter name
     */
    public function getValidations(): array
    {
        return [
            'action' => (new ValidationSet())->setRequired()
                ->addValidation(fn() => new IsAny(['process', 'complete', 'fail', 'delete'])),
            'ids' => (new ValidationSet())->setRequired()
                ->addValidation(fn() => new IsType(BasicTypes::Array)),
        ];
    }
    public function getInterceptors(Request $request, Response $response): array
    {
        return [$this->responseNormalizerInterceptor, $this->opportunityIdResponseInterceptor];
    }
}
