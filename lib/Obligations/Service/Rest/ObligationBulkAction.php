<?php

namespace Siren\Obligations\Service\Rest;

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
use Siren\Obligations\Core\Datastores\Obligation\Interfaces\ObligationDatastore;
use Siren\Obligations\Core\Models\Obligation;
use Siren\Obligations\Service\Providers\ObligationsServiceConfigurationProvider;
use Siren\Obligations\Service\Rest\Events\ObligationActionEvent;
use Siren\Obligations\Core\Services\ObligationStatusBroadcaster;
use Siren\Core\Service\Interceptors\ResponseNormalizerInterceptor;
use Siren\Opportunities\Service\Interceptors\OpportunityIdResponseInterceptor;

/**
 * Bulk action endpoint for performing operations on multiple obligations at once.
 *
 * Endpoint: POST /obligations/bulk
 *
 * Request format:
 * {
 *   "action": "approve|reject|markPending|markComplete|delete|permanent_delete",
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
 * - approve: Sets status to 'approved'
 * - reject: Sets status to 'rejected'
 * - markPending: Sets status to 'pending'
 * - markComplete: Sets status to 'complete'
 * - delete: Sets status to 'deleted' (soft delete)
 * - permanent_delete: Permanently removes records from the database
 */
class ObligationBulkAction implements Controller, HasMiddleware, HasValidations, HasInterceptors
{
    use CanCreateAuthMiddlewareFromCurrentContext;

    private const ACTION_AUTH_MAP = [
        'approve' => ActionTypes::Update,
        'reject' => ActionTypes::Update,
        'markPending' => ActionTypes::Update,
        'markComplete' => ActionTypes::Update,
        'delete' => ActionTypes::Delete,
        'permanent_delete' => ActionTypes::Delete,
    ];

    private const ACTION_STATUS_MAP = [
        'approve' => 'approved',
        'reject' => 'rejected',
        'markPending' => 'pending',
        'markComplete' => 'complete',
        'delete' => 'deleted',
    ];

    protected ObligationsServiceConfigurationProvider $config;
    protected CurrentContextResolverStrategy $currentContextResolver;
    protected ObligationDatastore $datastore;
    protected EventStrategy $event;
    protected Response $response;
    protected LoggerStrategy $logger;
    protected ResponseNormalizerInterceptor $responseNormalizerInterceptor;
    protected OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor;
    protected ObligationStatusBroadcaster $broadcaster;

    public function __construct(
        Response                                 $response,
        ObligationsServiceConfigurationProvider  $config,
        ObligationDatastore                      $datastore,
        LoggerStrategy                           $logger,
        EventStrategy                            $event,
        AuthPolicyEvaluatorService               $authPolicyEvaluatorService,
        CurrentContextResolverStrategy           $currentContextResolverStrategy,
        ResponseNormalizerInterceptor $responseNormalizerInterceptor,
        OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor,
        ObligationStatusBroadcaster $broadcaster
    ) {
        $this->authPolicyEvaluatorService = $authPolicyEvaluatorService;
        $this->event = $event;
        $this->response = $response;
        $this->config = $config;
        $this->datastore = $datastore;
        $this->logger = $logger;
        $this->currentContextResolver = $currentContextResolverStrategy;
        $this->responseNormalizerInterceptor = $responseNormalizerInterceptor;
        $this->opportunityIdResponseInterceptor = $opportunityIdResponseInterceptor;
        $this->broadcaster = $broadcaster;
    }

    /**
     * Executes the bulk action on the specified obligation IDs.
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

        // Handle status-change actions
        $status = self::ACTION_STATUS_MAP[$action] ?? null;

        if ($status === null) {
            $this->response->setError('Invalid action specified.', 400);
            return $this->response;
        }

        foreach ($ids as $id) {
            try {
                $obligationId = (int) $id;

                // Capture pre-update status so we can broadcast the
                // transition for reporting listeners. EventInterceptor's
                // ObligationActionEvent fires once for the whole bulk
                // request, so it can't carry per-record previous status.
                /** @var Obligation $existing */
                $existing = $this->datastore->find($obligationId);
                $previousStatus = $existing->getStatus();

                $this->datastore->update($obligationId, ['status' => $status]);
                $affected++;

                $this->broadcaster->broadcastIfChanged($obligationId, $status, $previousStatus);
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
                ->addValidation(fn() => new IsAny(['approve', 'reject', 'markPending', 'markComplete', 'delete', 'permanent_delete'])),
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
