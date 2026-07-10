<?php

namespace Siren\Conversions\Service\Rest;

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
use Siren\Vendor\PHPNomad\Rest\Interceptors\EventInterceptor;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Controller;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasInterceptors;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasMiddleware;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasValidations;
use Siren\Vendor\PHPNomad\Rest\Middleware\ValidationMiddleware;
use Siren\Vendor\PHPNomad\Rest\Validations\IsAny;
use Siren\Vendor\PHPNomad\Rest\Validations\IsType;
use Siren\Conversions\Core\Datastores\Conversion\Interfaces\ConversionDatastore;
use Siren\Conversions\Core\Models\Conversion;
use Siren\Conversions\Core\Services\ConversionApproveService;
use Siren\Conversions\Core\Services\ConversionRejectService;
use Siren\Conversions\Service\Providers\ConversionsServiceConfigurationProvider;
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
 * Actions:
 * - approve: Sets conversion status to 'complete' and broadcasts ConversionApproved event
 *            (triggers MarkObligationsAsPending to transition obligation from draft to pending)
 * - reject: Sets status to 'rejected' and broadcasts ConversionRejected event
 *           (triggers RejectObligations to transition obligation from draft to rejected)
 * - markPending: Sets status to 'pending'
 * - delete: Sets status to 'deleted' (soft delete)
 * - permanent_delete: Permanently removes records from the database
 *
 * @see \Siren\Conversions\Core\Services\ConversionApproveService
 * @see \Siren\Conversions\Core\Services\ConversionRejectService
 * @see \Siren\Conversions\Core\Listeners\MarkObligationsAsPending
 * @see \Siren\Incentives\Core\Handlers\RejectObligations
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

    private const ACTION_STATUS_MAP = [
        'approve' => 'approved',
        'reject' => 'rejected',
        'markPending' => 'pending',
        'delete' => 'deleted',
    ];

    protected ConversionsServiceConfigurationProvider $config;
    protected CurrentContextResolverStrategy $currentContextResolver;
    protected ConversionDatastore $datastore;
    protected ConversionApproveService $approveService;
    protected ConversionRejectService $rejectService;
    protected EventStrategy $event;
    protected Response $response;
    protected LoggerStrategy $logger;
    protected ResponseNormalizerInterceptor $responseNormalizerInterceptor;
    protected OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor;

    public function __construct(
        Response                                $response,
        ConversionsServiceConfigurationProvider $config,
        ConversionDatastore                     $datastore,
        ConversionApproveService                $approveService,
        ConversionRejectService                 $rejectService,
        LoggerStrategy                          $logger,
        EventStrategy                           $event,
        AuthPolicyEvaluatorService              $authPolicyEvaluatorService,
        CurrentContextResolverStrategy          $currentContextResolverStrategy,
        ResponseNormalizerInterceptor $responseNormalizerInterceptor,
        OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor
    ) {
        $this->authPolicyEvaluatorService = $authPolicyEvaluatorService;
        $this->event = $event;
        $this->response = $response;
        $this->config = $config;
        $this->datastore = $datastore;
        $this->approveService = $approveService;
        $this->rejectService = $rejectService;
        $this->logger = $logger;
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
        $action = $request->getParam('action');
        $ids = $request->getParam('ids');
        $affected = 0;

        // Handle permanent delete separately
        if ($action === 'permanent_delete') {
            foreach ($ids as $id) {
                try {
                    $this->datastore->delete((int) $id);
                    $affected++;
                } catch (RecordNotFoundException $e) {
                    // Skip non-existent records silently
                } catch (DatastoreErrorException $e) {
                    $this->logger->logException($e);
                    // Continue processing other records
                }
            }

            $this->response->setJson(['success' => true, 'affected' => $affected])->setStatus(200);
            return $this->response;
        }

        // Approve and reject delegate to their domain services so the obligation-transition
        // chain (ConversionApproved → MarkObligationsAsPending, ConversionRejected → RejectObligations)
        // stays owned in one place. See those services for the downstream contract.
        if ($action === 'approve') {
            $conversions = $this->fetchConversions($ids);
            if (!empty($conversions)) {
                $this->approveService->approveConversions(...$conversions);
                $affected = count($conversions);
            }

            $this->response->setJson(['success' => true, 'affected' => $affected])->setStatus(200);
            return $this->response;
        }

        if ($action === 'reject') {
            $conversions = $this->fetchConversions($ids);
            if (!empty($conversions)) {
                // affected reflects records whose ConversionRejected broadcast succeeded — not
                // just records found. Per-record errors inside the service are logged and
                // skipped, so a partially-successful bulk reject reports the actual number
                // of state transitions that landed.
                $affected = $this->rejectService->rejectConversions(...$conversions);
            }

            $this->response->setJson(['success' => true, 'affected' => $affected])->setStatus(200);
            return $this->response;
        }

        // Handle other status-change actions (markPending, delete)
        $status = self::ACTION_STATUS_MAP[$action] ?? null;

        if ($status === null) {
            $this->response->setError('Invalid action specified.', 400);
            return $this->response;
        }

        foreach ($ids as $id) {
            try {
                $this->datastore->update((int) $id, ['status' => $status]);
                $affected++;
            } catch (RecordNotFoundException $e) {
                // Skip non-existent records silently
            } catch (DatastoreErrorException $e) {
                $this->logger->logException($e);
                // Continue processing other records
            }
        }

        $this->response->setJson(['success' => true, 'affected' => $affected])->setStatus(200);
        return $this->response;
    }

    /**
     * Fetches conversion models for the given IDs.
     *
     * @param array $ids Array of conversion IDs
     * @return Conversion[] Array of conversion models
     */
    protected function fetchConversions(array $ids): array
    {
        $conversions = [];
        foreach ($ids as $id) {
            try {
                $conversions[] = $this->datastore->find((int) $id);
            } catch (RecordNotFoundException $e) {
                // Skip non-existent records
            } catch (DatastoreErrorException $e) {
                $this->logger->logException($e);
            }
        }
        return $conversions;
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
