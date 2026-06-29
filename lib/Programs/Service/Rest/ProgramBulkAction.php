<?php

namespace Siren\Programs\Service\Rest;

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
use Siren\Programs\Core\Datastores\Program\Interfaces\ProgramDatastore;
use Siren\Programs\Core\Models\Program;
use Siren\Programs\Service\Providers\ProgramsServiceConfigurationProvider;
use Siren\Programs\Service\Rest\Events\ProgramActionEvent;
use Siren\Core\Service\Interceptors\ResponseNormalizerInterceptor;
use Siren\Opportunities\Service\Interceptors\OpportunityIdResponseInterceptor;

/**
 * Bulk action endpoint for performing operations on multiple programs at once.
 *
 * Endpoint: POST /programs/bulk
 *
 * Request format:
 * {
 *   "action": "activate|deactivate|delete|restore|permanent_delete",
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
 * - activate: Sets status to 'active'
 * - deactivate: Sets status to 'inactive'
 * - delete: Sets status to 'deleted' (soft delete)
 * - restore: Sets status to 'inactive' (restores from trash for review)
 * - permanent_delete: Permanently removes records from the database
 *
 * Authorization is based on the action type: activate/deactivate/restore require Update permission,
 * delete and permanent_delete require Delete permission.
 *
 * @see \Siren\Programs\Service\Rest\DeleteProgram For single-item delete (with two-stage behavior)
 * @see \Siren\Programs\Service\Rest\UpdateProgram For single-item update
 */
class ProgramBulkAction implements Controller, HasMiddleware, HasValidations, HasInterceptors
{
    use CanCreateAuthMiddlewareFromCurrentContext;

    private const ACTION_AUTH_MAP = [
        'activate' => ActionTypes::Update,
        'deactivate' => ActionTypes::Update,
        'restore' => ActionTypes::Update,
        'delete' => ActionTypes::Delete,
        'permanent_delete' => ActionTypes::Delete,
    ];

    private const ACTION_STATUS_MAP = [
        'activate' => 'active',
        'deactivate' => 'inactive',
        'restore' => 'inactive',
        'delete' => 'deleted',
    ];

    protected ProgramsServiceConfigurationProvider $endpointBaseConfigProvider;
    protected CurrentContextResolverStrategy $currentContextResolver;
    protected ProgramDatastore $datastore;
    protected EventStrategy $event;
    protected Response $response;
    protected LoggerStrategy $logger;
    protected ResponseNormalizerInterceptor $responseNormalizerInterceptor;
    protected OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor;

    public function __construct(
        Response                             $response,
        ProgramsServiceConfigurationProvider $config,
        ProgramDatastore                     $datastore,
        LoggerStrategy                       $logger,
        EventStrategy                        $event,
        AuthPolicyEvaluatorService           $authPolicyEvaluatorService,
        CurrentContextResolverStrategy       $currentContextResolverStrategy,
        ResponseNormalizerInterceptor $responseNormalizerInterceptor,
        OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor
    ) {
        $this->authPolicyEvaluatorService = $authPolicyEvaluatorService;
        $this->event = $event;
        $this->response = $response;
        $this->endpointBaseConfigProvider = $config;
        $this->datastore = $datastore;
        $this->logger = $logger;
        $this->currentContextResolver = $currentContextResolverStrategy;
        $this->responseNormalizerInterceptor = $responseNormalizerInterceptor;
        $this->opportunityIdResponseInterceptor = $opportunityIdResponseInterceptor;
    }

    /**
     * Executes the bulk action on the specified program IDs.
     *
     * For status-change actions (activate, deactivate, delete), updates the status field.
     * For permanent_delete, removes records from the database entirely.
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
        return $this->endpointBaseConfigProvider->getEndpointBase() . '/bulk';
    }

    /**
     * Returns middleware stack with dynamic auth based on the requested action.
     *
     * @param Request $request The HTTP request containing the 'action' parameter
     * @return array Middleware stack
     */
    public function getMiddleware(Request $request): array
    {
        $action = $request->getParam('action') ?? 'activate';
        $authType = self::ACTION_AUTH_MAP[$action] ?? ActionTypes::Update;

        return [
            $this->createAuthMiddlewareFromCurrentContext($authType, Program::class),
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
                ->addValidation(fn() => new IsAny(['activate', 'deactivate', 'restore', 'delete', 'permanent_delete'])),
            'ids' => (new ValidationSet())->setRequired()
                ->addValidation(fn() => new IsType(BasicTypes::Array)),
        ];
    }

    /**
     * @inheritDoc
     */
    public function getInterceptors(Request $request, Response $response): array
    {
        $action = $request->getParam('action') ?? 'activate';
        $authType = self::ACTION_AUTH_MAP[$action] ?? ActionTypes::Update;

        return [
            new EventInterceptor(fn() => new ProgramActionEvent($authType, $request, $response), $this->event), $this->responseNormalizerInterceptor, $this->opportunityIdResponseInterceptor
        ];
    }
}
