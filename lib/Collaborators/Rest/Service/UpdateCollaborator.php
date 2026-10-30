<?php

namespace Siren\Collaborators\Rest\Service;

use Siren\Collaborators\Core\Models\Alias;
use Siren\Core\Service\Middlewares\ReferencedRecordsMiddlewareFactory;
use Siren\Validations\Core\InOrder;
use Siren\Validations\Core\IsListOf;
use Siren\Validations\Core\IsEmailAddress;
use Siren\Validations\Core\IsOneOf;
use Siren\Validations\Core\IsWholeNumber;
use Siren\Validations\Core\Limits;
use Siren\Core\Service\Interceptors\OnSuccess;
use Siren\Core\Interfaces\RunsInUnitOfWork;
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
use Siren\Collaborators\Core\Services\TrackingCodeService;
use Siren\Collaborators\Service\Validations\IsAvailableTrackingCode;
use Siren\Validations\Core\IsText;
use Siren\Collaborators\Service\Providers\CollaboratorsServiceConfigurationProvider;
use Siren\Collaborators\Core\Services\ApplicationDecisions;
use Siren\Collaborators\Core\Services\CollaboratorJoins;
use Siren\Collaborators\Core\Models\CollaboratorMemberships;
use Siren\Core\Service\Interceptors\AfterSuccess;
use Siren\Collaborators\Service\Rest\Events\CollaboratorActionEvent;
use Siren\Collaborators\Rest\Service\Middleware\MutateCreateCollaboratorArguments;
use Siren\Collaborators\Rest\Service\Services\CollaboratorFromRequestService;
use Siren\Core\Service\Middlewares\OwnerAccessMiddlewareFactory;
use Siren\Core\Service\Interceptors\ResponseNormalizerInterceptor;
use Siren\Opportunities\Service\Interceptors\OpportunityIdResponseInterceptor;

class UpdateCollaborator implements Controller, HasValidations, HasMiddleware, HasInterceptors, RunsInUnitOfWork
{
    use UpdateController;
    use CanCreateAuthMiddlewareFromCurrentContext;

    /**
     * What a collaborator may change on their own record: the fields the
     * portal profile screen sends. `trackingId` is the name the referral code
     * listener reads, `referralCode` is the name the portal sends.
     */
    public const OWNER_EDITABLE_FIELDS = ['fullName', 'nickname', 'referralCode', 'trackingId'];

    /**
     * Fields a collaborator is told they may not change (403). Anything else
     * that is not editable is dropped from the request.
     */
    public const OWNER_PROTECTED_FIELDS = ['status', 'email', 'programs', 'groups', 'distributors'];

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
    protected OwnerAccessMiddlewareFactory $ownerAccess;

    protected ReferencedRecordsMiddlewareFactory $references;
    protected ApplicationDecisions $decisions;
    protected CollaboratorJoins $joins;

    /** What the collaborator belonged to before this request changed it, when it names memberships. */
    protected ?CollaboratorMemberships $membershipsBefore = null;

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
        OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor,
        OwnerAccessMiddlewareFactory $ownerAccess,
        ReferencedRecordsMiddlewareFactory $references,
        TrackingCodeService $trackingCodes,
        ApplicationDecisions $decisions,
        CollaboratorJoins $joins
    )
    {
        $this->joins = $joins;
        $this->decisions = $decisions;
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
        $this->currentContextResolver = $currentContextResolverStrategy;
        $this->responseNormalizerInterceptor = $responseNormalizerInterceptor;
        $this->opportunityIdResponseInterceptor = $opportunityIdResponseInterceptor;
        $this->ownerAccess = $ownerAccess;
        $this->trackingCodes = $trackingCodes;
    }

    /**
     * @inheritDoc
     */
    public function getValidations(): array
    {
        return [
            'id' => (new ValidationSet())->setRequired()->addValidation(fn() => new IsWholeNumber(1, Limits::MAX_SAFE_INTEGER)),
            'fullName' => (new ValidationSet())->addValidation(fn() => new IsText(Collaborator::FULL_NAME_LENGTH, 1)),
            'nickname' => (new ValidationSet())->addValidation(fn() => new IsText(Collaborator::NICKNAME_LENGTH)),
            'programs' => (new ValidationSet())->addValidation(fn() => (new InOrder(
                IsListOf::ofIds(),
                new IdsExist($this->programDatastore, $this->logger)
            ))),
            // Bound by listeners of the action event, which unpack them into typed calls.
            'distributors' => (new ValidationSet())->addValidation(fn() => IsListOf::ofIds()->nullable()),
            'groups' => (new ValidationSet())->addValidation(fn() => IsListOf::ofIds()->nullable()),
            'email' => (new ValidationSet())->addValidation(fn() => new InOrder(
                new IsEmailAddress(Collaborator::EMAIL_LENGTH),
                new IsUniqueDatabaseValue($this->datastore, 'id')
            )),
            'status' => (new ValidationSet())->addValidation(fn() => new IsOneOf($this->statusProvider->getUpdateStatuses())),
            // A tracking code has one holder. An empty code is allowed: on
            // create it means "generate one", on update "leave it as it is".
            'trackingId' => (new ValidationSet())->addValidation(fn() => new InOrder(
                (new IsText(Alias::CODE_LENGTH))->nullable(),
                new IsAvailableTrackingCode($this->trackingCodes, 'id')
            )),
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
     * A status change that approves or declines an application is announced
     * by {@see ApplicationDecisions}, inside the request's unit of work on
     * Siren Cloud, so the decision's email job is saved with the change.
     *
     * Junction bindings for programs and distributors are handled by the
     * CollaboratorActionEvent listeners (BindCollaboratorToPrograms,
     * BindCollaboratorToDistributors) which run via EventInterceptor after
     * this method returns. What they added is announced after them, by
     * {@see CollaboratorJoins}, so an active collaborator who gains programs,
     * distributors or groups raises one joined event.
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

            // What they belong to now, so what this edit adds can be
            // announced once the listeners have bound it.
            $this->membershipsBefore = $this->namesMemberships($request)
                ? $this->joins->snapshot((int) $request->getParam('id'))
                : null;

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

            // A status change can approve or decline an application. That
            // is announced once, with the record after the change, and the
            // collaborator is emailed. Then re-fetch to get the updated record.
            if ($record instanceof Collaborator) {
                $this->decisions->announce($record);
            }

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
            // Org-wide sessions pass. A collaborator passes only for their own id,
            // and gets 404 for anyone else's.
            $this->ownerAccess->forCollaborator('id'),
            // The owner check decides whose record. This one decides whether
            // the session may update collaborators at all, so a session that
            // may only read them, such as a connected site holding just
            // connect:records:read, cannot write through this route.
            $this->createAuthMiddlewareFromCurrentContext(ActionTypes::Update, Collaborator::class),
            // A collaborator editing their own record may send only what the
            // portal profile screen offers. Status, email, and program, group,
            // and distributor membership decide what they are paid, so those
            // stay with the org.
            $this->ownerAccess->editableFields(self::OWNER_EDITABLE_FIELDS, self::OWNER_PROTECTED_FIELDS),
            new RecordExistsMiddleware($this->datastore, 'id'),
            new ValidationMiddleware($this),
            // Every record this request names must exist in the caller's scope.
            $this->references->forSubject(Collaborator::class, [
                'programs' => $this->programDatastore,
            ]),
        ];
    }

    /**
     * @inheritDoc
     */
    public function getInterceptors(Request $request, Response $response): array
    {
        return [
            // Listeners of the action event write the record's related rows, so it
            // is only broadcast when the record itself was saved.
            new OnSuccess(new EventInterceptor(fn() => new CollaboratorActionEvent(ActionTypes::Update, $request, $response), $this->event)),
            // After the listeners above bound the memberships.
            new AfterSuccess(fn() => $this->joins->announceSince($this->membershipsBefore)),
            $this->responseNormalizerInterceptor, $this->opportunityIdResponseInterceptor
        ];
    }

    /**
     * Whether the request sets programs, distributors or groups.
     */
    protected function namesMemberships(Request $request): bool
    {
        foreach (['programs', 'distributors', 'groups'] as $kind) {
            if ($request->hasParam($kind)) {
                return true;
            }
        }

        return false;
    }
}