<?php

namespace Siren\Collaborators\Service\Rest;

use Siren\Vendor\PHPNomad\Auth\Enums\ActionTypes;
use Siren\Vendor\PHPNomad\Auth\Interfaces\CurrentContextResolverStrategy;
use Siren\Vendor\PHPNomad\Auth\Interfaces\HasSession;
use Siren\Vendor\PHPNomad\Auth\Services\AuthPolicyEvaluatorService;
use Siren\Vendor\PHPNomad\Auth\Traits\CanCreateAuthMiddlewareFromCurrentContext;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Framework\Middlewares\RecordExistsMiddleware;
use Siren\Vendor\PHPNomad\Framework\Traits\UpdateController;
use Siren\Core\Service\Validations\IdsExist;
use Siren\Vendor\PHPNomad\Framework\Validations\IsUniqueDatabaseValue;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Rest\Enums\BasicTypes;
use Siren\Vendor\PHPNomad\Rest\Factories\ValidationSet;
use Siren\Vendor\PHPNomad\Rest\Interceptors\EventInterceptor;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Controller;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasInterceptors;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasMiddleware;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasValidations;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Http\Interfaces\Response;
use Siren\Vendor\PHPNomad\Rest\Middleware\ValidationMiddleware;
use Siren\Vendor\PHPNomad\Rest\Validations\IsAny;
use Siren\Vendor\PHPNomad\Rest\Validations\IsEmail;
use Siren\Vendor\PHPNomad\Rest\Validations\IsType;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Collaborators\Core\Interfaces\CollaboratorStatusProvider;
use Siren\Programs\Core\Datastores\Program\Interfaces\ProgramDatastore;
use Siren\Collaborators\Core\Models\Adapters\CollaboratorAdapter;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Collaborators\Service\Providers\CollaboratorsServiceConfigurationProvider;
use Siren\Collaborators\Service\Rest\Events\CollaboratorActionEvent;
use Siren\Collaborators\Service\Rest\Middleware\MutateCreateCollaboratorArguments;
use Siren\Collaborators\Service\Rest\Services\CollaboratorFromRequestService;
use Siren\Core\Service\Middlewares\OwnerBoundAccessMiddleware;
use Siren\Core\Service\Interceptors\ResponseNormalizerInterceptor;
use Siren\Opportunities\Service\Interceptors\OpportunityIdResponseInterceptor;

class UpdateCollaborator implements Controller, HasValidations, HasMiddleware, HasInterceptors
{
    use UpdateController;
    use CanCreateAuthMiddlewareFromCurrentContext;

    protected CollaboratorsServiceConfigurationProvider $endpointBaseConfigProvider;
    protected MutateCreateCollaboratorArguments $mutateCreateCollaboratorArguments;
    protected HasSession $currentSessionProvider;
    protected CurrentContextResolverStrategy $currentContextResolver;
    protected CollaboratorFromRequestService $collaboratorFromRequestService;
    protected EventStrategy $event;
    protected ProgramDatastore $programDatastore;
    protected CollaboratorStatusProvider $statusProvider;
    protected ResponseNormalizerInterceptor $responseNormalizerInterceptor;
    protected OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor;

    public function __construct(
        Response                                  $response,
        CollaboratorsServiceConfigurationProvider $config,
        CollaboratorDatastore                     $collaboratorDatastore,
        CollaboratorAdapter                       $adapter,
        LoggerStrategy                            $logger,
        AuthPolicyEvaluatorService                $authPolicyEvaluatorService,
        CollaboratorFromRequestService            $collaboratorFromRequestService,
        CurrentContextResolverStrategy            $currentContextResolverStrategy,
        EventStrategy                             $eventStrategy,
        ProgramDatastore                          $programDatastore,
        CollaboratorStatusProvider                $statusProvider,
        ResponseNormalizerInterceptor $responseNormalizerInterceptor,
        OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor
    )
    {
        $this->authPolicyEvaluatorService = $authPolicyEvaluatorService;
        $this->programDatastore = $programDatastore;
        $this->statusProvider = $statusProvider;
        $this->event = $eventStrategy;
        $this->collaboratorFromRequestService = $collaboratorFromRequestService;
        $this->response = $response;
        $this->endpointBaseConfigProvider = $config;
        $this->datastore = $collaboratorDatastore;
        $this->adapter = $adapter;
        $this->logger = $logger;
        $this->currentContextResolver = $currentContextResolverStrategy;
        $this->responseNormalizerInterceptor = $responseNormalizerInterceptor;
        $this->opportunityIdResponseInterceptor = $opportunityIdResponseInterceptor;
    }

    /**
     * @inheritDoc
     */
    public function getValidations(): array
    {
        $isString = (new ValidationSet())->addValidation(fn() => new IsType(BasicTypes::String));

        return [
            'id' => (new ValidationSet())->setRequired()->addValidation(fn() => new IsType(BasicTypes::Integer)),
            'fullName' => $isString,
            'nickname' => $isString,
            'programs' => (new ValidationSet())
                ->addValidation(fn() => new IsType(BasicTypes::Array))
                ->addValidation(fn() => new IdsExist($this->programDatastore, $this->logger)),
            'email' => (new ValidationSet())
                ->addValidation(fn() => new IsEmail())
                ->addValidation(fn() => new IsUniqueDatabaseValue($this->datastore, 'id')),
            'status' => (new ValidationSet())->addValidation(fn() => new IsAny($this->statusProvider->getUpdateStatuses()))
        ];
    }

    /** @inheritDoc */
    protected function buildAttributes(Request $request): array
    {
        return $this->collaboratorFromRequestService->getCollaboratorAttributes($request);
    }

    /**
     * Override UpdateController::getResponse to return the updated record in the response body.
     * The base trait only sets status 200 without a body, which causes frontend JSON parse errors.
     *
     * Junction bindings for programs and distributors are handled by the
     * CollaboratorActionEvent listeners (BindCollaboratorToPrograms,
     * BindCollaboratorToDistributors) which run via EventInterceptor after
     * this method returns.
     *
     * @see \Siren\Incentives\Core\Handlers\Interceptors\BindCollaboratorToPrograms::handle()
     * @see \Siren\Distributions\Service\Handlers\Interceptors\BindCollaboratorToDistributors::handle()
     *
     * @inheritDoc
     */
    public function getResponse(Request $request): Response
    {
        try {
            // Fetch current record first to compare unchanged unique fields
            $record = $this->datastore->find($request->getParam('id'));
            $attributes = $this->buildAttributes($request);

            // Strip unchanged email to avoid duplicate check triggering on same value.
            // The vendor duplicate check doesn't correctly handle updates where the
            // unique field value is unchanged, so we exclude it from the update.
            if (isset($attributes['email']) && $attributes['email'] === $record->getEmail()) {
                unset($attributes['email']);
            }

            // Updating a record when there's nothing to update throws an exception.
            // This ensures that the request continues even if nothing updates.
            if (!empty($attributes)) {
                $this->datastore->update($request->getParam('id'), $attributes);
            }

            // Re-fetch to get updated record
            $record = $this->datastore->find($request->getParam('id'));

            $this->response
                ->setJson($this->adapter->toArray($record))
                ->setStatus(200);
        } catch (RecordNotFoundException $e) {
            $this->response
                ->setError('No record found with that ID.', 404);
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);

            $this->response
                ->setError('Something went wrong when trying to complete the request.', 500);
        }

        return $this->response;
    }

    /** @inheritDoc */
    public function getEndpoint(): string
    {
        return $this->endpointBaseConfigProvider->getEndpointBase() . '/{id}';
    }

    /** @inheritDoc */
    public function getMiddleware(Request $request): array
    {
        return [
            // OwnerBoundAccessMiddleware allows access if user is admin OR owns the resource
            // This enables collaborators to update their own profile (limited fields)
            new OwnerBoundAccessMiddleware($this->datastore, 'id', [ActionTypes::Update]),
            new RecordExistsMiddleware($this->datastore, 'id'),
            new ValidationMiddleware($this),
        ];
    }

    /**
     * @inheritDoc
     */
    public function getInterceptors(Request $request, Response $response): array
    {
        return [
            new EventInterceptor(fn() => new CollaboratorActionEvent(ActionTypes::Update, $request, $response), $this->event), $this->responseNormalizerInterceptor, $this->opportunityIdResponseInterceptor
        ];
    }
}