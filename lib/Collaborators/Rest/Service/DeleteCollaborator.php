<?php

namespace Siren\Collaborators\Rest\Service;

use Siren\Vendor\PHPNomad\Auth\Enums\ActionTypes;
use Siren\Vendor\PHPNomad\Auth\Interfaces\CurrentContextResolverStrategy;
use Siren\Vendor\PHPNomad\Auth\Services\AuthPolicyEvaluatorService;
use Siren\Vendor\PHPNomad\Auth\Traits\CanCreateAuthMiddlewareFromCurrentContext;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Framework\Middlewares\RecordExistsMiddleware;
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
use Siren\Vendor\PHPNomad\Rest\Validations\IsType;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Collaborators\Core\Exceptions\CollaboratorDeletionRefusedException;
use Siren\Collaborators\Core\Models\Adapters\CollaboratorAdapter;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Collaborators\Service\Providers\CollaboratorsServiceConfigurationProvider;
use Siren\Collaborators\Service\Rest\Events\CollaboratorActionEvent;
use Siren\Core\Service\Interceptors\ResponseNormalizerInterceptor;
use Siren\Core\Service\Rest\ApiErrorCode;
use Siren\Opportunities\Service\Interceptors\OpportunityIdResponseInterceptor;

/**
 * DELETE endpoint for deleting a collaborator.
 *
 * Endpoint: DELETE /collaborators/{id}
 *
 * Behavior:
 * - First DELETE on a record: Soft delete (sets status to 'deleted'), returns the updated record with 200
 * - Second DELETE on an already soft-deleted record: Permanent delete, returns 204 No Content
 *
 * This two-stage delete allows users to recover soft-deleted records while still
 * providing a way to permanently remove data when needed.
 *
 * @see \Siren\Collaborators\Rest\Service\UpdateCollaborator Similar update pattern
 * @see \Siren\Collaborators\Rest\Service\CollaboratorBulkAction For bulk delete operations
 */
class DeleteCollaborator implements Controller, HasMiddleware, HasValidations, HasInterceptors
{
    use CanCreateAuthMiddlewareFromCurrentContext;

    protected CollaboratorsServiceConfigurationProvider $endpointBaseConfigProvider;
    protected CurrentContextResolverStrategy $currentContextResolver;
    protected CollaboratorDatastore $datastore;
    protected CollaboratorAdapter $adapter;
    protected EventStrategy $event;
    protected Response $response;
    protected LoggerStrategy $logger;
    protected ResponseNormalizerInterceptor $responseNormalizerInterceptor;
    protected OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor;

    public function __construct(
        Response                                  $response,
        CollaboratorsServiceConfigurationProvider $config,
        CollaboratorDatastore                     $datastore,
        CollaboratorAdapter                       $adapter,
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
        $this->adapter = $adapter;
        $this->logger = $logger;
        $this->currentContextResolver = $currentContextResolverStrategy;
        $this->responseNormalizerInterceptor = $responseNormalizerInterceptor;
        $this->opportunityIdResponseInterceptor = $opportunityIdResponseInterceptor;
    }

    /**
     * Deletes a collaborator using two-stage delete behavior.
     *
     * If the collaborator's status is not 'deleted', performs a soft delete by setting
     * status to 'deleted' and returns the updated record with 200 OK.
     *
     * If the collaborator's status is already 'deleted', performs a permanent delete
     * removing the record from the database and returns 204 No Content.
     *
     * @param Request $request The HTTP request containing the 'id' parameter
     * @return Response Response with status 200 (soft delete), 204 (permanent delete), or error status on failure, 422 when a payout to the collaborator is still unpaid, processing or failed
     */
    public function getResponse(Request $request): Response
    {
        try {
            $id = (int) $request->getParam('id');

            /** @var Collaborator $collaborator */
            $collaborator = $this->datastore->find($id);

            // Deleting someone only invited cancels the invitation: the
            // record goes, rather than sitting in the trash.
            if ($collaborator->getStatus() === 'deleted' || $collaborator->getStatus() === Collaborator::INVITED) {
                // Already soft-deleted, perform permanent delete
                $this->datastore->delete($id);
                $this->response->setStatus(204);
            } else {
                // Soft delete
                $this->datastore->update($id, ['status' => 'deleted']);
                $collaborator = $this->datastore->find($id);
                $this->response->setJson($this->adapter->toArray($collaborator))->setStatus(200);
            }
        } catch (RecordNotFoundException $e) {
            $this->response->setError('No record found with that ID.', 404);
        } catch (CollaboratorDeletionRefusedException $e) {
            // Money is still owed to them. Nothing was deleted.
            ApiErrorCode::respond($this->response, $e->getMessage(), 422, ApiErrorCode::COLLABORATOR_DELETION_REFUSED);
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
            $this->response->setError('Something went wrong when trying to delete the collaborator.', 500);
        }

        return $this->response;
    }

    /**
     * @inheritDoc
     */
    public function getMethod(): string
    {
        return Method::Delete;
    }

    /**
     * @inheritDoc
     */
    public function getEndpoint(): string
    {
        return $this->endpointBaseConfigProvider->getEndpointBase() . '/{id}';
    }

    /**
     * @inheritDoc
     */
    public function getMiddleware(Request $request): array
    {
        return [
            $this->createAuthMiddlewareFromCurrentContext(ActionTypes::Delete, Collaborator::class),
            new ValidationMiddleware($this),
            new RecordExistsMiddleware($this->datastore, 'id'),
        ];
    }

    /**
     * Returns validation rules for the delete endpoint request parameters.
     *
     * @return array<string, ValidationSet> Validation sets keyed by parameter name
     */
    public function getValidations(): array
    {
        return [
            'id' => (new ValidationSet())->setRequired()
                ->addValidation(fn() => new IsType(BasicTypes::Integer)),
        ];
    }

    /**
     * @inheritDoc
     */
    public function getInterceptors(Request $request, Response $response): array
    {
        return [
            new EventInterceptor(fn() => new CollaboratorActionEvent(ActionTypes::Delete, $request, $response), $this->event), $this->responseNormalizerInterceptor, $this->opportunityIdResponseInterceptor
        ];
    }
}
