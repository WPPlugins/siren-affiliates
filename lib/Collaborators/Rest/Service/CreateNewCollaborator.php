<?php

namespace Siren\Collaborators\Rest\Service;

use Siren\Collaborators\Core\Models\Alias;
use Siren\Core\Service\Middlewares\ReferencedRecordsMiddlewareFactory;
use Siren\Validations\Core\InOrder;
use Siren\Validations\Core\IsListOf;
use Siren\Validations\Core\IsEmailAddress;
use Siren\Validations\Core\IsOneOf;
use Siren\Validations\Core\Unless;
use Siren\Collaborators\Core\Interfaces\HeldCollaboratorCreate;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Rest\Exceptions\RestException;
use Siren\Vendor\PHPNomad\Rest\Middleware\CallbackMiddleware;
use Siren\Core\Service\Interceptors\OnSuccess;
use Siren\Core\Interfaces\RunsInUnitOfWork;
use Siren\Vendor\PHPNomad\Auth\Enums\ActionTypes;
use Siren\Vendor\PHPNomad\Auth\Interfaces\CurrentContextResolverStrategy;
use Siren\Vendor\PHPNomad\Auth\Interfaces\HasSession;
use Siren\Vendor\PHPNomad\Auth\Services\AuthPolicyEvaluatorService;
use Siren\Vendor\PHPNomad\Auth\Traits\CanCreateAuthMiddlewareFromCurrentContext;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Framework\Traits\CreateController;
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
use Siren\Collaborators\Core\Services\TrackingCodeService;
use Siren\Collaborators\Service\Validations\IsAvailableTrackingCode;
use Siren\Validations\Core\IsText;
use Siren\Collaborators\Service\Providers\CollaboratorsServiceConfigurationProvider;
use Siren\Collaborators\Service\Rest\Events\CollaboratorActionEvent;
use Siren\Collaborators\Rest\Service\Middleware\MutateCreateCollaboratorArguments;
use Siren\Collaborators\Rest\Service\Services\CollaboratorFromRequestService;
use Siren\Core\Service\Interceptors\ResponseNormalizerInterceptor;
use Siren\Opportunities\Service\Interceptors\OpportunityIdResponseInterceptor;

/**
 * POST /collaborators: creates a collaborator.
 *
 * On a platform with stores, a create may be held instead
 * ({@see HeldCollaboratorCreate}). In Siren Cloud that is a connected store
 * creating someone the organization already has, and the store doesn't. The
 * store gets a record of its own, held until the person confirms by email,
 * and the answer a create for someone new gets: 201, with the store's own
 * record under the address it sent. Every other create makes a new
 * collaborator, and an address already in use is refused.
 */
class CreateNewCollaborator implements Controller, HasValidations, HasMiddleware, HasInterceptors, RunsInUnitOfWork
{
    use CreateController {
        getResponse as protected createRecord;
    }
    use CanCreateAuthMiddlewareFromCurrentContext;

    /** @var \WeakMap<Request, true> The requests whose create is held. */
    protected \WeakMap $held;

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
    protected TrackingCodeService $trackingCodes;

    protected ReferencedRecordsMiddlewareFactory $references;

    public function __construct(
        Response                                  $response,
        CollaboratorsServiceConfigurationProvider $config,
        CollaboratorDatastore                     $collaboratorDatastore,
        CollaboratorAdapter                       $adapter,
        LoggerStrategy                            $logger,
        MutateCreateCollaboratorArguments         $mutateCreateCollaboratorArguments,
        CollaboratorFromRequestService            $collaboratorFromRequestService,
        CurrentContextResolverStrategy            $currentContextResolverStrategy,
        EventStrategy                             $eventStrategy,
        AuthPolicyEvaluatorService                $authPolicyEvaluatorService,
        ProgramDatastore                          $programDatastore,
        CollaboratorStatusProvider                $statusProvider,
        ResponseNormalizerInterceptor $responseNormalizerInterceptor,
        OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor,
        ReferencedRecordsMiddlewareFactory $references,
        TrackingCodeService $trackingCodes,
        protected HeldCollaboratorCreate $heldCreates
    )
    {
        $this->held = new \WeakMap();
        $this->references = $references;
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
        $this->mutateCreateCollaboratorArguments = $mutateCreateCollaboratorArguments;
        $this->currentContextResolver = $currentContextResolverStrategy;
        $this->responseNormalizerInterceptor = $responseNormalizerInterceptor;
        $this->opportunityIdResponseInterceptor = $opportunityIdResponseInterceptor;
        $this->trackingCodes = $trackingCodes;
    }

    /**
     * @inheritDoc
     */
    public function getValidations(): array
    {
        return [
            // Optional. Someone invited by email, or added to a chain with
            // only an address, fills in their own name later. Screens and
            // emails fall back through CollaboratorDisplayName.
            'fullName' => (new ValidationSet())
                ->addValidation(fn() => (new IsText(Collaborator::FULL_NAME_LENGTH))->nullable()),
            // Must be sent, and may be empty: the editor leaves it blank when
            // a collaborator has no nickname.
            'nickname' => (new ValidationSet())->setRequired()
                ->addValidation(fn() => new IsText(Collaborator::NICKNAME_LENGTH)),
            'programs' => (new ValidationSet())->addValidation(fn() => (new InOrder(
                IsListOf::ofIds(),
                new IdsExist($this->programDatastore, $this->logger)
            ))),
            // Bound by listeners of the action event, which unpack them into typed calls.
            'distributors' => (new ValidationSet())->addValidation(fn() => IsListOf::ofIds()->nullable()),
            'groups' => (new ValidationSet())->addValidation(fn() => IsListOf::ofIds()->nullable()),
            'email' => (new ValidationSet())
                ->setRequired()
                ->addValidation(fn() => new InOrder(
                    new IsEmailAddress(Collaborator::EMAIL_LENGTH),
                    // A held create makes no record under the address.
                    new Unless(fn(Request $request): bool => isset($this->held[$request]), new IsUniqueDatabaseValue($this->datastore))
                )),
            'status' => (new ValidationSet())->setRequired()
                ->addValidation(fn() => new IsOneOf($this->statusProvider->getCreateStatuses())),
            // A tracking code has one holder. An empty code is allowed: on
            // create it means "generate one", on update "leave it as it is".
            'trackingId' => (new ValidationSet())->addValidation(fn() => new InOrder(
                (new IsText(Alias::CODE_LENGTH))->nullable(),
                new IsAvailableTrackingCode($this->trackingCodes, null)
            )),
        ];
    }


    /** @inheritDoc */
    protected function buildAttributes(Request $request): array
    {
        // A collaborator with no name is stored with an empty one.
        return $this->collaboratorFromRequestService->getCollaboratorAttributes($request) + ['fullName' => ''];
    }

    /** @inheritDoc */
    public function getEndpoint(): string
    {
        return $this->endpointBaseConfigProvider->getEndpointBase();
    }

    /** @inheritDoc */
    public function getMiddleware(Request $request): array
    {
        return [
            $this->createAuthMiddlewareFromCurrentContext(ActionTypes::Create, Collaborator::class),
            new CallbackMiddleware(function (Request $request): void {
                try {
                    if ($this->heldCreates->holds($request)) {
                        $this->held[$request] = true;
                    }
                } catch (DatastoreErrorException $e) {
                    $this->logger->logException($e);
                    throw new RestException('Something went wrong when trying to complete the request.', [], 500);
                }
            }),
            new ValidationMiddleware($this),
            // Every record this request names must exist in the caller's scope.
            $this->references->forSubject(Collaborator::class, [
                'programs' => $this->programDatastore,
            ]),
            // A held record gets no tracking code until the person confirms.
            new CallbackMiddleware(function (Request $request): void {
                if (!isset($this->held[$request])) {
                    $this->mutateCreateCollaboratorArguments->process($request);
                }
            }),
        ];
    }

    /** @inheritDoc */
    public function getResponse(Request $request): Response
    {
        if (!isset($this->held[$request])) {
            return $this->createRecord($request);
        }

        try {
            $record = $this->heldCreates->hold($request);
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);

            return $this->response->setError('Something went wrong when trying to complete the request.', 500);
        }

        // The store reads its held record under the address it sent.
        return $this->response
            ->setJson(['email' => trim((string) $request->getParam('email'))] + $this->adapter->toArray($record))
            ->setStatus(201);
    }

    /**
     * @inheritDoc
     */
    public function getInterceptors(Request $request, Response $response): array
    {
        $interceptors = [$this->responseNormalizerInterceptor, $this->opportunityIdResponseInterceptor];

        // A held create made only the store's held record, which binds
        // nothing until the person confirms, so nothing announces a create.
        if (isset($this->held[$request])) {
            return $interceptors;
        }

        return [
            // Listeners of the action event write the record's related rows, so it
            // is only broadcast when the record itself was saved.
            new OnSuccess(new EventInterceptor(fn() => new CollaboratorActionEvent(ActionTypes::Create, $request, $response), $this->event)),
            ...$interceptors,
        ];
    }
}