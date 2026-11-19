<?php

namespace Siren\Conversions\Rest\Service;

use Siren\Core\Core\Exceptions\BulkDeleteInterruptedException;
use Siren\Core\Core\Exceptions\DeletionBlockedException;
use Siren\Core\Service\Middlewares\ReferencedRecordsMiddlewareFactory;
use Siren\Conversions\Core\Datastores\Conversion\Interfaces\ConversionDatastore;
use Siren\Vendor\PHPNomad\Auth\Enums\ActionTypes;
use Siren\Vendor\PHPNomad\Auth\Interfaces\CurrentContextResolverStrategy;
use Siren\Vendor\PHPNomad\Auth\Services\AuthPolicyEvaluatorService;
use Siren\Vendor\PHPNomad\Auth\Traits\CanCreateAuthMiddlewareFromCurrentContext;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Http\Enums\Method;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Http\Interfaces\Response;
use Siren\Vendor\PHPNomad\Rest\Enums\BasicTypes;
use Siren\Vendor\PHPNomad\Rest\Factories\ValidationSet;
use Siren\Vendor\PHPNomad\Rest\Interceptors\EventInterceptor;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Controller;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasInterceptors;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasMiddleware;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasValidations;
use Siren\Vendor\PHPNomad\Rest\Middleware\ValidationMiddleware;
use Siren\Vendor\PHPNomad\Rest\Validations\IsAny;
use Siren\Vendor\PHPNomad\Rest\Validations\IsType;
use Siren\Conversions\Core\Models\Conversion;
use Siren\Conversions\Core\Services\ConversionBulkActionService;
use Siren\Conversions\Rest\Service\Providers\ConversionsServiceConfigurationProvider;
use Siren\Conversions\Service\Rest\Events\ConversionActionEvent;
use Siren\Core\Service\Interceptors\ResponseNormalizerInterceptor;
use Siren\Opportunities\Service\Interceptors\OpportunityIdResponseInterceptor;

/**
 * Bulk action endpoint for performing operations on multiple conversions at once.
 *
 * Endpoint: POST /conversions/bulk
 *
 * Request format:
 * {
 *   "action": "approve|reject|markPending|delete|permanent_delete",
 *   "ids": [1, 2, 3]
 * }
 *
 * Response format:
 * {
 *   "success": true,
 *   "affected": 3
 * }
 *
 * The action branching and each action's obligation side-effects live in
 * {@see ConversionBulkActionService}; this controller reads the params, hands
 * them to that service, and shapes the JSON envelope. It still owns the dynamic
 * per-action auth map (used by middleware/interceptors) because auth is resolved
 * before the request reaches the service.
 *
 * Actions:
 * - approve: Sets conversion status to 'complete' and broadcasts ConversionApproved event
 *            (triggers MarkObligationsAsApproved to transition obligation from draft to approved).
 *            A conversion that is approved already is left as it is.
 * - reject: Sets status to 'rejected' and broadcasts ConversionRejected event
 *           (triggers RejectObligations to transition obligation from draft to rejected)
 * - markPending: Sets status to 'pending' and broadcasts ConversionPending
 * - delete: Sets status to 'deleted' (soft delete)
 * - permanent_delete: Permanently removes records from the database
 *
 * @see \Siren\Conversions\Core\Services\ConversionBulkActionService
 * @see \Siren\Conversions\Core\Services\ConversionApproveService
 * @see \Siren\Conversions\Core\Services\ConversionRejectService
 */
class ConversionBulkAction implements Controller, HasMiddleware, HasValidations, HasInterceptors
{
    use CanCreateAuthMiddlewareFromCurrentContext;

    private const ACTION_AUTH_MAP = [
        'approve' => ActionTypes::Update,
        'reject' => ActionTypes::Update,
        'markPending' => ActionTypes::Update,
        'delete' => ActionTypes::Delete,
        'permanent_delete' => ActionTypes::Delete,
    ];

    protected ConversionsServiceConfigurationProvider $config;
    protected CurrentContextResolverStrategy $currentContextResolver;
    protected ConversionBulkActionService $bulkActionService;
    protected EventStrategy $event;
    protected Response $response;
    protected ResponseNormalizerInterceptor $responseNormalizerInterceptor;
    protected OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor;

    protected ReferencedRecordsMiddlewareFactory $references;
    protected ConversionDatastore $bulkRecords;

    public function __construct(
        Response                                $response,
        ConversionsServiceConfigurationProvider $config,
        ConversionBulkActionService             $bulkActionService,
        EventStrategy                           $event,
        AuthPolicyEvaluatorService              $authPolicyEvaluatorService,
        CurrentContextResolverStrategy          $currentContextResolverStrategy,
        ResponseNormalizerInterceptor           $responseNormalizerInterceptor,
        OpportunityIdResponseInterceptor        $opportunityIdResponseInterceptor,
        ReferencedRecordsMiddlewareFactory $references,
        ConversionDatastore $bulkRecords
    ) {
        $this->references = $references;
        $this->bulkRecords = $bulkRecords;
        $this->authPolicyEvaluatorService = $authPolicyEvaluatorService;
        $this->event = $event;
        $this->response = $response;
        $this->config = $config;
        $this->bulkActionService = $bulkActionService;
        $this->currentContextResolver = $currentContextResolverStrategy;
        $this->responseNormalizerInterceptor = $responseNormalizerInterceptor;
        $this->opportunityIdResponseInterceptor = $opportunityIdResponseInterceptor;
    }

    /**
     * Executes the bulk action on the specified conversion IDs.
     *
     * @param Request $request The HTTP request containing 'action' and 'ids' parameters
     * @return Response Response with success status and count of affected records
     */
    public function getResponse(Request $request): Response
    {
        try {
            $affected = $this->bulkActionService->apply(
                $request->getParam('action'),
                $request->getParam('ids')
            );
        } catch (DeletionBlockedException $e) {
            // Nothing was deleted. The message says which records are in the way.
            $this->response->setError($e->getMessage(), 409);
            return $this->response;
        } catch (BulkDeleteInterruptedException $e) {
            // The run stopped partway. The message names who was deleted,
            // who failed and who was not tried.
            $this->response->setError($e->getMessage(), 422);
            return $this->response;
        }

        if ($affected === null) {
            $this->response->setError('Invalid action specified.', 400);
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
     * Returns middleware stack with dynamic auth based on the requested action.
     *
     * @param Request $request The HTTP request containing the 'action' parameter
     * @return array Middleware stack
     */
    public function getMiddleware(Request $request): array
    {
        $action = $request->getParam('action') ?? 'approve';
        $authType = self::ACTION_AUTH_MAP[$action] ?? ActionTypes::Update;

        return [
            $this->createAuthMiddlewareFromCurrentContext($authType, Conversion::class),
            new ValidationMiddleware($this),
            // Caps the list, and keeps only ids that exist in the caller's scope.
            $this->references->forBulkIds($this->bulkRecords),
        ];
    }

    /**
     * Returns validation rules for the bulk action request parameters.
     *
     * @return array<string, ValidationSet> Validation sets keyed by parameter name
     */
    public function getValidations(): array
    {
        return [
            'action' => (new ValidationSet())->setRequired()
                ->addValidation(fn() => new IsAny(['approve', 'reject', 'markPending', 'delete', 'permanent_delete'])),
            'ids' => (new ValidationSet())->setRequired()
                ->addValidation(fn() => new IsType(BasicTypes::Array)),
        ];
    }

    /**
     * @inheritDoc
     */
    public function getInterceptors(Request $request, Response $response): array
    {
        $action = $request->getParam('action') ?? 'approve';
        $authType = self::ACTION_AUTH_MAP[$action] ?? ActionTypes::Update;

        return [
            new EventInterceptor(fn() => new ConversionActionEvent($authType, $request, $response), $this->event), $this->responseNormalizerInterceptor, $this->opportunityIdResponseInterceptor
        ];
    }
}
