<?php

namespace Siren\Collaborators\Service\Rest;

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
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DuplicateEntryException;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Collaborators\Core\Events\CollaboratorAccountReady;
use Siren\Collaborators\Core\Events\CollaboratorAddedToProgram;
use Siren\Collaborators\Core\Events\CollaboratorRemovedFromProgram;
use Siren\Collaborators\Core\Interfaces\CollaboratorsProgramsDatastore;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Collaborators\Service\Providers\CollaboratorsServiceConfigurationProvider;
use Siren\Collaborators\Service\Rest\Events\CollaboratorActionEvent;
use Siren\Distributions\Core\Datastores\Distributor\Interfaces\DistributorDatastore;
use Siren\Distributions\Core\Interfaces\CollaboratorsDistributorsDatastore;
use Siren\Programs\Core\Datastores\Program\Interfaces\ProgramDatastore;
use Siren\Core\Service\Interceptors\ResponseNormalizerInterceptor;
use Siren\Opportunities\Service\Interceptors\OpportunityIdResponseInterceptor;

/**
 * Bulk action endpoint for performing operations on multiple collaborators at once.
 *
 * Endpoint: POST /collaborators/bulk
 *
 * Request format:
 * {
 *   "action": "activate|deactivate|restore|delete|permanent_delete|addToProgram|removeFromProgram|sendSignupEmail",
 *   "ids": [1, 2, 3],
 *   "programId": 1  // Required for addToProgram/removeFromProgram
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
 * - restore: Sets status to 'inactive' (restores from trash for review)
 * - delete: Sets status to 'deleted' (soft delete)
 * - permanent_delete: Permanently removes records from the database
 * - addToProgram: Adds collaborators to a program (requires programId)
 * - removeFromProgram: Removes collaborators from a program (requires programId)
 * - sendSignupEmail: Sends the signup/registration email to each collaborator
 *
 * Authorization is based on the action type: activate/deactivate/restore require Update permission,
 * delete and permanent_delete require Delete permission.
 *
 * @see \Siren\Collaborators\Service\Rest\DeleteCollaborator For single-item delete (with two-stage behavior)
 * @see \Siren\Collaborators\Service\Rest\UpdateCollaborator For single-item update
 */
class CollaboratorBulkAction implements Controller, HasMiddleware, HasValidations, HasInterceptors
{
    use CanCreateAuthMiddlewareFromCurrentContext;

    private const ACTION_AUTH_MAP = [
        'activate' => ActionTypes::Update,
        'deactivate' => ActionTypes::Update,
        'restore' => ActionTypes::Update,
        'delete' => ActionTypes::Delete,
        'permanent_delete' => ActionTypes::Delete,
        'addToProgram' => ActionTypes::Update,
        'removeFromProgram' => ActionTypes::Update,
        'addToDistributor' => ActionTypes::Update,
        'removeFromDistributor' => ActionTypes::Update,
        'sendSignupEmail' => ActionTypes::Update,
    ];

    private const ACTION_STATUS_MAP = [
        'activate' => 'active',
        'deactivate' => 'inactive',
        'restore' => 'inactive',
        'delete' => 'deleted',
    ];

    protected CollaboratorsServiceConfigurationProvider $endpointBaseConfigProvider;
    protected CurrentContextResolverStrategy $currentContextResolver;
    protected CollaboratorDatastore $datastore;
    protected CollaboratorsProgramsDatastore $collaboratorsPrograms;
    protected ProgramDatastore $programs;
    protected CollaboratorsDistributorsDatastore $collaboratorsDistributors;
    protected DistributorDatastore $distributors;
    protected EventStrategy $event;
    protected Response $response;
    protected LoggerStrategy $logger;
    protected ResponseNormalizerInterceptor $responseNormalizerInterceptor;
    protected OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor;

    public function __construct(
        Response                                  $response,
        CollaboratorsServiceConfigurationProvider $config,
        CollaboratorDatastore                     $datastore,
        CollaboratorsProgramsDatastore            $collaboratorsPrograms,
        ProgramDatastore                          $programs,
        CollaboratorsDistributorsDatastore        $collaboratorsDistributors,
        DistributorDatastore                      $distributors,
        LoggerStrategy                            $logger,
        EventStrategy                             $event,
        AuthPolicyEvaluatorService                $authPolicyEvaluatorService,
        CurrentContextResolverStrategy            $currentContextResolverStrategy,
        ResponseNormalizerInterceptor $responseNormalizerInterceptor,
        OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor
    ) {
        $this->authPolicyEvaluatorService = $authPolicyEvaluatorService;
        $this->event = $event;
        $this->response = $response;
        $this->endpointBaseConfigProvider = $config;
        $this->datastore = $datastore;
        $this->collaboratorsPrograms = $collaboratorsPrograms;
        $this->programs = $programs;
        $this->collaboratorsDistributors = $collaboratorsDistributors;
        $this->distributors = $distributors;
        $this->logger = $logger;
        $this->currentContextResolver = $currentContextResolverStrategy;
        $this->responseNormalizerInterceptor = $responseNormalizerInterceptor;
        $this->opportunityIdResponseInterceptor = $opportunityIdResponseInterceptor;
    }

    /**
     * Executes the bulk action on the specified collaborator IDs.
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

        // Handle program assignment actions
        if ($action === 'addToProgram' || $action === 'removeFromProgram') {
            $programId = (int) $request->getParam('programId');

            if ($programId <= 0) {
                $this->response->setError('programId is required for this action.', 400);
                return $this->response;
            }

            // Validate program exists
            try {
                $this->programs->find($programId);
            } catch (RecordNotFoundException $e) {
                $this->response->setError('Program not found.', 404);
                return $this->response;
            }

            foreach ($ids as $id) {
                try {
                    if ($action === 'addToProgram') {
                        $this->datastore->addCollaboratorToProgram((int) $id, $programId);
                        $this->event->broadcast(new CollaboratorAddedToProgram((int) $id, $programId));
                    } else {
                        $this->datastore->removeCollaboratorFromProgram((int) $id, $programId);
                        $this->event->broadcast(new CollaboratorRemovedFromProgram((int) $id, $programId));
                    }
                    $affected++;
                } catch (DuplicateEntryException $e) {
                    // Already in program, count as success for add
                    if ($action === 'addToProgram') {
                        $affected++;
                    }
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

        // Handle distributor assignment actions
        if ($action === 'addToDistributor' || $action === 'removeFromDistributor') {
            $distributorId = (int) $request->getParam('distributorId');

            if ($distributorId <= 0) {
                $this->response->setError('distributorId is required for this action.', 400);
                return $this->response;
            }

            try {
                $this->distributors->find($distributorId);
            } catch (RecordNotFoundException $e) {
                $this->response->setError('Distributor not found.', 404);
                return $this->response;
            }

            foreach ($ids as $id) {
                try {
                    if ($action === 'addToDistributor') {
                        $this->collaboratorsDistributors->bind((int) $id, $distributorId);
                    } else {
                        $this->collaboratorsDistributors->deleteWhere([
                            ['column' => 'collaboratorId', 'operator' => '=', 'value' => (int) $id],
                            ['column' => 'distributorId', 'operator' => '=', 'value' => $distributorId],
                        ]);
                    }
                    $affected++;
                } catch (DuplicateEntryException $e) {
                    // Already bound — treat as success for add
                    if ($action === 'addToDistributor') {
                        $affected++;
                    }
                } catch (RecordNotFoundException $e) {
                    // Skip non-existent records silently
                } catch (DatastoreErrorException $e) {
                    $this->logger->logException($e);
                }
            }

            $this->response->setJson(['success' => true, 'affected' => $affected])->setStatus(200);
            return $this->response;
        }

        // Handle send signup email action
        if ($action === 'sendSignupEmail') {
            foreach ($ids as $id) {
                try {
                    /** @var Collaborator $collaborator */
                    $collaborator = $this->datastore->find((int) $id);
                    $this->event->broadcast(new CollaboratorAccountReady($collaborator));
                    $affected++;
                } catch (RecordNotFoundException $e) {
                    // Skip non-existent records silently
                } catch (DatastoreErrorException $e) {
                    $this->logger->logException($e);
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
            $this->createAuthMiddlewareFromCurrentContext($authType, Collaborator::class),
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
                ->addValidation(fn() => new IsAny(['activate', 'deactivate', 'restore', 'delete', 'permanent_delete', 'addToProgram', 'removeFromProgram', 'addToDistributor', 'removeFromDistributor', 'sendSignupEmail'])),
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
            new EventInterceptor(fn() => new CollaboratorActionEvent($authType, $request, $response), $this->event), $this->responseNormalizerInterceptor, $this->opportunityIdResponseInterceptor
        ];
    }
}
