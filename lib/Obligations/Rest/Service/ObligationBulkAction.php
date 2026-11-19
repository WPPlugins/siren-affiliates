<?php

namespace Siren\Obligations\Rest\Service;

use Siren\Core\Core\Exceptions\BulkDeleteInterruptedException;
use Siren\Core\Core\Exceptions\DeletionBlockedException;
use Siren\Core\Service\Middlewares\ReferencedRecordsMiddlewareFactory;
use Siren\Obligations\Core\Datastores\Obligation\Interfaces\ObligationDatastore;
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
use Siren\Obligations\Core\Models\Obligation;
use Siren\Obligations\Core\Services\ObligationBulkActionService;
use Siren\Obligations\Rest\Service\Providers\ObligationsServiceConfigurationProvider;
use Siren\Obligations\Service\Rest\Events\ObligationActionEvent;
use Siren\Core\Service\Interceptors\ResponseNormalizerInterceptor;
use Siren\Opportunities\Service\Interceptors\OpportunityIdResponseInterceptor;

/**
 * Bulk action endpoint for performing operations on multiple obligations at once.
 *
 * Endpoint: POST /obligations/bulk
 *
 * Request format:
 * {
 *   "action": "approve|reject|markComplete|restore|delete|permanent_delete",
 *   "ids": [1, 2, 3]
 * }
 *
 * Response format:
 * {
 *   "success": true,
 *   "affected": 3
 * }
 *
 * Actions:
 * - approve: Sets a draft or rejected obligation to 'approved', so the next
 *   fulfillment pays it. Leaves any other obligation, and any obligation in a
 *   payout, as it is.
 * - reject: Sets status to 'rejected'
 * - markComplete: Sets status to 'complete'
 * - restore: Takes a deleted obligation out of the trash. It becomes 'draft'
 *   when held for review, 'approved' otherwise, or 'complete' when in a payout.
 * - delete: Sets status to 'deleted' (soft delete)
 * - permanent_delete: Permanently removes records from the database
 */
class ObligationBulkAction implements Controller, HasMiddleware, HasValidations, HasInterceptors
{
    use CanCreateAuthMiddlewareFromCurrentContext;

    private const ACTION_AUTH_MAP = [
        'approve' => ActionTypes::Update,
        'reject' => ActionTypes::Update,
        'markComplete' => ActionTypes::Update,
        'restore' => ActionTypes::Update,
        'delete' => ActionTypes::Delete,
        'permanent_delete' => ActionTypes::Delete,
    ];

    protected ObligationsServiceConfigurationProvider $config;
    protected CurrentContextResolverStrategy $currentContextResolver;
    protected EventStrategy $event;
    protected Response $response;
    protected ObligationBulkActionService $bulkActionService;
    protected ResponseNormalizerInterceptor $responseNormalizerInterceptor;
    protected OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor;

    protected ReferencedRecordsMiddlewareFactory $references;
    protected ObligationDatastore $bulkRecords;

    public function __construct(
        Response                                 $response,
        ObligationsServiceConfigurationProvider  $config,
        ObligationBulkActionService              $bulkActionService,
        EventStrategy                            $event,
        AuthPolicyEvaluatorService               $authPolicyEvaluatorService,
        CurrentContextResolverStrategy           $currentContextResolverStrategy,
        ResponseNormalizerInterceptor $responseNormalizerInterceptor,
        OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor,
        ReferencedRecordsMiddlewareFactory $references,
        ObligationDatastore $bulkRecords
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
     * Executes the bulk action on the specified obligation IDs.
     *
     * @param Request $request The HTTP request containing 'action' and 'ids' parameters
     * @return Response Response with success status and count of affected records
     */
    public function getResponse(Request $request): Response
    {
        // The interesting part — that a status change is an obligation transition
        // to broadcast per record, not just a column write — is owned by
        // {@see ObligationBulkActionService}. This controller only translates the
        // request into that call and builds the JSON envelope. The action set is
        // already constrained by getValidations().
        try {
            $affected = $this->bulkActionService->apply(
                (string) $request->getParam('action'),
                $request->getParam('ids') ?? []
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
            $this->createAuthMiddlewareFromCurrentContext($authType, Obligation::class),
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
                ->addValidation(fn() => new IsAny(['approve', 'reject', 'markComplete', 'restore', 'delete', 'permanent_delete'])),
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
            new EventInterceptor(fn() => new ObligationActionEvent($authType, $request, $response), $this->event), $this->responseNormalizerInterceptor, $this->opportunityIdResponseInterceptor
        ];
    }
}
