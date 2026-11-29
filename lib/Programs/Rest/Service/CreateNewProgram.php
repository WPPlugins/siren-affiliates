<?php

namespace Siren\Programs\Rest\Service;

use Siren\Programs\Core\Services\MoneyFlips;
use Siren\Programs\Core\Interfaces\ProgramStatusProvider;
use Siren\Programs\Rest\Service\Middlewares\ProgramReadyForLiveMiddlewareFactory;
use Siren\Programs\Core\Services\ProgramStatusTransitions;
use Siren\Validations\Core\IsListOf;
use Siren\Validations\Core\IsStoredAmount;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Core\Service\Middlewares\ReferencedRecordsMiddlewareFactory;
use Siren\Programs\Service\Rest\Services\ValidatesProgramFields;
use Siren\Validations\Core\IsOneOf;
use Siren\Validations\Core\IsWholeNumber;
use Siren\Validations\Core\Limits;
use Siren\Core\Interfaces\UnitOfWork;
use Siren\Programs\Core\Interfaces\CollaboratorGroupSaveLock;
use Siren\Programs\Service\Services\ProgramBoundGroup;
use Siren\Vendor\PHPNomad\Auth\Enums\ActionTypes;
use Siren\Vendor\PHPNomad\Auth\Interfaces\CurrentContextResolverStrategy;
use Siren\Vendor\PHPNomad\Auth\Interfaces\HasSession;
use Siren\Vendor\PHPNomad\Auth\Services\AuthPolicyEvaluatorService;
use Siren\Vendor\PHPNomad\Auth\Traits\CanCreateAuthMiddlewareFromCurrentContext;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Framework\Traits\CreateController;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Rest\Enums\BasicTypes;
use Siren\Vendor\PHPNomad\Rest\Factories\ValidationSet;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Controller;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasInterceptors;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasMiddleware;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasValidations;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Http\Interfaces\Response;
use Siren\Vendor\PHPNomad\Rest\Middleware\ValidationMiddleware;
use Siren\Vendor\PHPNomad\Rest\Validations\IsAny;
use Siren\Vendor\PHPNomad\Rest\Validations\IsType;
use Siren\Vendor\PHPNomad\Rest\Validations\KeysAreAny;
use Siren\Programs\Core\Datastores\Program\Interfaces\ProgramDatastore;
use Siren\Programs\Core\Models\Adapters\ProgramAdapter;
use Siren\Programs\Core\Models\Program;
use Siren\Programs\Core\Models\ProgramSave;
use Siren\Programs\Core\Models\ProgramSaveOutcome;
use Siren\Programs\Rest\Service\Middlewares\ProgramReadyForLiveGuard;
use Siren\Programs\Service\Services\ProgramSaveService;
use Siren\Programs\Rest\Service\Providers\ProgramsServiceConfigurationProvider;
use Siren\Programs\Service\Rest\Events\ProgramActionEvent;
use Siren\Programs\Rest\Service\Services\ProgramFromRequestService;
use Siren\Commerce\Interfaces\CurrencyProviderService;
use Siren\Engagements\Core\Interfaces\EngagementTriggerStrategyProviderService;
use Siren\Engagements\Core\Services\ConfiguredTriggers;
use Siren\Incentives\Core\Events\EngagementTypeValidationsInitiated;
use Siren\Incentives\Core\Events\IncentiveResolverValidationsInitiated;
use Siren\Incentives\Core\Events\IncentiveValidationsInitiated;
use Siren\Incentives\Core\Interfaces\IncentiveResolverStorageService;
use Siren\Incentives\Core\Interfaces\IncentiveStorageService;
use Siren\Core\Service\Interceptors\ResponseNormalizerInterceptor;
use Siren\Opportunities\Service\Interceptors\OpportunityIdResponseInterceptor;
use Siren\Programs\Rest\Service\Services\ChosenPostConversionActions;
use Siren\Core\Core\Services\CurrentMemberId;
use Siren\Programs\Core\Interfaces\SaleRuleProvider;
use Siren\Programs\Service\Rest\Services\SaleRuleFields;
use Siren\Programs\Core\Models\Program as CreatedProgram;
use Siren\Programs\Service\Handlers\Interceptors\SaveProgramSetupProgress;
use Siren\Vendor\PHPNomad\Rest\Exceptions\RestException;
use Siren\Programs\Service\Services\ProgramStatusGuard;
use Siren\Programs\Service\Services\ProgramStatusWriter;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DuplicateEntryException;
use Siren\Users\Core\Enums\Capabilities;
use Siren\Users\Service\Middleware\RequiresCapabilityMiddlewareFactory;

/**
 * POST /programs. Creates one program, live or as a draft.
 *
 * getResponse() hands the create to ProgramSaveService (see its class
 * comment for the order). A create that binds a collaborator group holds
 * that group, so the group can't switch structure or go away between this
 * create's readiness read and its commit (see CollaboratorGroupSaveLock). A
 * lock row can't be taken inside the platform's unit, so this route is not
 * marked RunsInUnitOfWork. The service, in order:
 *
 * 1. Holds the group ProgramBoundGroup::forSave() names for the request, if
 *    any. A busy group is answered 409 with context
 *    `['type' => 'GROUP_BUSY', 'groupId' => <id>]`, and a group lock row or
 *    binding that can't be read is logged with the group id and answered
 *    500 with context `['type' => 'GROUP_LOCK_UNREADABLE']`. Nothing is
 *    created. A create takes no program lock, since no other request can
 *    name the program before it answers.
 * 2. Asks the readiness check, through ProgramReadyForLiveGuard, so a live
 *    create that isn't ready answers 422 before its unit opens and before
 *    anything is written.
 * 3. Inside its unit of work, saving only when createWrites() answers below
 *    400: the insert, a draft's go-live mark (ProgramStatusWriter::created()),
 *    createWrites() (the answer and ProgramActionEvent, whose settings
 *    listeners run inside the unit and the lock), and last the record of a
 *    live program, which announces it.
 *
 * When a step after the insert fails on WordPress, where no transaction
 * undoes the insert, the service deletes the program it inserted, unless it
 * was already announced. A DuplicateEntryException is answered 409, and any
 * other datastore error is logged and answered 500. The route raises no
 * ProgramStatusChanged: a create reports no move.
 *
 * The class must not implement RunsInUnitOfWork. CreateNewProgramTest pins
 * the missing marker, and RunsRoutesAsAdmin fails any marked route that takes
 * a CollaboratorGroupSaveLock.
 *
 * A draft needs only `name` and `status`. Every other field is checked only
 * when sent, and `setupProgress` only against
 * SaveProgramSetupProgress::STEP_KEYS.
 *
 * It takes ProgramStatusGuard, ProgramStatusWriter, UnitOfWork, CollaboratorGroupSaveLock, ProgramBoundGroup, the bound
 * ProgramStatusProvider and ProgramReadyForLiveMiddlewareFactory as
 * constructor dependencies, and builds ProgramSaveService from them.
 *
 * @see ProgramSaveService
 */
class CreateNewProgram implements Controller, HasValidations, HasMiddleware, HasInterceptors
{
    use CreateController;
    use CanCreateAuthMiddlewareFromCurrentContext;
    use ValidatesProgramFields;

    protected RequiresCapabilityMiddlewareFactory $capabilityMiddleware;
    protected ChosenPostConversionActions $chosenActions;
    protected ProgramsServiceConfigurationProvider $endpointBaseConfigProvider;
    protected HasSession $currentSessionProvider;
    protected CurrentContextResolverStrategy $currentContextResolver;
    protected IncentiveStorageService $incentiveStorageService;
    protected IncentiveResolverStorageService $incentiveResolverStorageService;
    protected CurrencyProviderService $currencyProviderService;
    protected ProgramFromRequestService $programFromRequestService;
    protected EngagementTriggerStrategyProviderService $engagementStrategyProviderService;
    protected EventStrategy $event;
    protected ResponseNormalizerInterceptor $responseNormalizerInterceptor;
    protected OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor;

    protected ReferencedRecordsMiddlewareFactory $references;
    protected CollaboratorDatastore $collaborators;
    protected ProgramDatastore $programs;

    /** The statuses a create may send. */
    protected ProgramStatusProvider $statuses;

    /** Builds the guard's middleware for the readiness check. */
    protected ProgramReadyForLiveMiddlewareFactory $readiness;

    public function __construct(
        Response                                 $response,
        ProgramsServiceConfigurationProvider     $config,
        ProgramDatastore                         $programDatastore,
        ProgramAdapter                           $adapter,
        LoggerStrategy                           $logger,
        IncentiveStorageService                  $incentiveStorageService,
        IncentiveResolverStorageService          $incentiveResolverStorageService,
        CurrencyProviderService                  $currencyProviderService,
        ProgramFromRequestService                $programFromRequestService,
        EngagementTriggerStrategyProviderService $engagementStrategyProviderService,
        EventStrategy                            $event,
        AuthPolicyEvaluatorService               $authPolicyEvaluatorService,
        CurrentContextResolverStrategy           $currentContextResolverStrategy,
        ResponseNormalizerInterceptor $responseNormalizerInterceptor,
        OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor,
        ReferencedRecordsMiddlewareFactory $references,
        CollaboratorDatastore $collaborators,
        RequiresCapabilityMiddlewareFactory $capabilityMiddleware,
        ChosenPostConversionActions $chosenActions,
        protected ProgramStatusGuard $guard,
        protected ProgramStatusWriter $statusWriter,
        protected UnitOfWork $unitOfWork,
        protected CollaboratorGroupSaveLock $groupLock,
        protected ProgramBoundGroup $boundGroup,
        protected ?CurrentMemberId $member = null,
        // Last and optional, so a construction that predates them still builds. The container
        // supplies the bound status list and the factory. Without them the route builds the defaults.
        ?ProgramStatusProvider $statuses = null,
        ?ProgramReadyForLiveMiddlewareFactory $readiness = null,
        // The sale rules, one boolean field each. The container supplies them.
        protected ?SaleRuleProvider $saleRules = null,
        protected ?MoneyFlips $flips = null
    )
    {
        $this->statuses = $statuses ?? new \Siren\Programs\Service\Providers\ProgramStatusProvider();
        $this->readiness = $readiness ?? new ProgramReadyForLiveMiddlewareFactory($guard, $logger);
        $this->chosenActions = $chosenActions;
        $this->capabilityMiddleware = $capabilityMiddleware;
        $this->references = $references;
        $this->collaborators = $collaborators;
        $this->authPolicyEvaluatorService = $authPolicyEvaluatorService;
        $this->event = $event;
        $this->programFromRequestService = $programFromRequestService;
        $this->incentiveStorageService = $incentiveStorageService;
        $this->incentiveResolverStorageService = $incentiveResolverStorageService;
        $this->engagementStrategyProviderService = $engagementStrategyProviderService;
        $this->response = $response;
        $this->endpointBaseConfigProvider = $config;
        $this->datastore = $programDatastore;
        $this->programs = $programDatastore;
        $this->adapter = $adapter;
        $this->currencyProviderService = $currencyProviderService;
        $this->logger = $logger;
        $this->currentContextResolver = $currentContextResolverStrategy;
        $this->responseNormalizerInterceptor = $responseNormalizerInterceptor;
        $this->opportunityIdResponseInterceptor = $opportunityIdResponseInterceptor;
    }

    /**
     * @return ValidationSet[]
     */
    protected function getIncentiveValidations(string $incentiveType): array
    {
        $event = new IncentiveValidationsInitiated($incentiveType, ActionTypes::Create);
        $this->event->broadcast($event);

        // The arguments an incentive needs are required before a program goes live, not before it is saved.
        // ProgramReadyForLiveMiddleware names the missing ones for a live create.
        return array_map(fn(ValidationSet $validation): ValidationSet => $validation->setRequired(false), $event->getValidations());
    }

    /**
     * @return ValidationSet[]
     */
    protected function getIncentiveResolverValidations(string $incentiveResolverType): array
    {
        $event = new IncentiveResolverValidationsInitiated($incentiveResolverType, ActionTypes::Create);
        $this->event->broadcast($event);

        return $event->getValidations();
    }

    /**
     * @return ValidationSet[]
     */
    protected function getEngagementTypeResolverValidations(array $engagementTypes): array
    {
        $event = new EngagementTypeValidationsInitiated($engagementTypes, ActionTypes::Create);
        $this->event->broadcast($event);

        return $event->getValidations();
    }

    /**
     * @inheritDoc
     */
    public function getValidations(): array
    {
        // A new program pays in the currency the request names.
        $payoutLimit = fn(int $minimum) => (new IsStoredAmount(
            $this->currencyProviderService,
            fn(Request $request) => self::textOrEmpty($request->getParam('units')),
            $minimum
        ))->nullable();

        $fields = $this->programFieldValidations(true, fn() => ConfiguredTriggers::keys($this->engagementStrategyProviderService->getAll()), $payoutLimit);

        // A draft needs only a name and a status. Everything else is checked when it is sent,
        // and ProgramReadyForLiveMiddleware says what a live create still lacks.
        $fields['description']->setRequired(false);
        $fields['engagementTypes']->setRequired(false);

        return array_merge($fields, SaleRuleFields::validations($this->saleRules), [
            'incentiveType' => (new ValidationSet())->addValidation(fn() => new IsOneOf($this->incentiveStorageService->getKeys())),
            'incentiveResolverType' => (new ValidationSet())->addValidation(fn() => new IsOneOf($this->incentiveResolverStorageService->getKeys())),
            'units' => (new ValidationSet())->addValidation(fn() => new IsOneOf($this->currencyProviderService->getCurrencyIdentifiers())),
            'setupProgress' => (new ValidationSet())->addValidation(fn() => (new IsListOf(
                fn($step) => in_array($step, SaveProgramSetupProgress::STEP_KEYS, true) ? [] : [['field' => '', 'message' => 'must be a step of the setup wizard']],
                50
            ))->nullable()),
            'status' => (new ValidationSet())->setRequired()->addValidation(fn() => new IsOneOf($this->statuses->getCreateStatuses())),
        ]);
    }

    /** @inheritDoc */
    protected function buildAttributes(Request $request): array
    {
        // A draft sends a name alone, and the table's other columns take an empty value.
        return $this->programFromRequestService->getProgramAttributes($request)
            + ['description' => '', 'incentiveType' => '', 'incentiveResolverType' => '', 'units' => ''];
    }

    /**
     * Hands the create to ProgramSaveService, which holds the group the
     * request binds, asks the readiness check, inserts the program, records
     * its status and go-live mark, runs createWrites() and, where no
     * transaction undoes the insert, deletes a program it inserted and did
     * not finish. The route answers what the service hands back.
     *
     * @inheritDoc
     * @throws RestException When the program is not ready, its status is not allowed, or its group is busy or can't be locked.
     */
    public function getResponse(Request $request): Response
    {
        try {
            $attributes = $this->buildAttributes($request);
            $status = (string) ($attributes['status'] ?? ProgramStatusTransitions::ACTIVE);
            $params = $request->getParams();

            $record = null;

            $save = ProgramSave::create($status, $params, function () use ($attributes, &$record) {
                return $record = $this->datastore->create($attributes);
            })
                ->withGroupFrom($params)
                ->byActor($this->member?->get())
                ->withWrites(function () use ($request, &$record): int {
                    // The service checked that the insert returned a program before it runs this.
                    assert($record instanceof CreatedProgram);

                    return $this->createWrites($request, $record);
                })
                ->commitWhen(fn($answer): bool => is_int($answer) && $answer < 400);

            return $this->answer($this->saves($request)->save($save));
        } catch (DuplicateEntryException $e) {
            // Expected state, not a failure: the record already exists, and the 409 says so.
            $this->response->setError('Duplicate entry.', 409);
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
            $this->response->setError('Something went wrong when trying to complete the request.', 500);
        }

        return $this->response;
    }

    /**
     * The service for this create, built from what the route holds. A create
     * takes no program lock, since no other request can name the program
     * before it answers.
     */
    protected function saves(Request $request): ProgramSaveService
    {
        return new ProgramSaveService(
            new ProgramReadyForLiveGuard($this->readiness->forProgram(null, $this->guard), $request),
            $this->statusWriter,
            $this->logger,
            null,
            $this->groupLock,
            $this->boundGroup,
            $this->unitOfWork,
            $this->event,
            $this->programs,
            $this->flips
        );
    }

    /**
     * The create's own writes, after the insert and a draft's go-live mark and
     * before a live program is recorded: the answer, then ProgramActionEvent,
     * whose listeners write the settings and bindings inside the unit and the
     * group lock. A datastore error is answered here, so the service undoes
     * the create.
     *
     * @return int The status this answer has, which commitWhen() checks.
     */
    protected function createWrites(Request $request, CreatedProgram $record): int
    {
        try {
            $this->response
                ->setJson($this->adapter->toArray($record))
                ->setStatus(201);

            $this->event->broadcast(new ProgramActionEvent(ActionTypes::Create, $request, $this->response));

            return 201;
        } catch (DuplicateEntryException $e) {
            // Expected state, not a failure: the record already exists, and the 409 says so.
            $this->response->setError('Duplicate entry.', 409);

            return 409;
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
            $this->response->setError('Something went wrong when trying to complete the request.', 500);

            return 500;
        }
    }

    /**
     * Answers what the service handed back, as the editor redesign note's
     * outcome table gives it. A refusal by the readiness check never comes
     * back as an outcome: ProgramReadyForLiveGuard throws the route's answer.
     *
     * @throws RestException For a group that is busy or can't be locked.
     */
    protected function answer(ProgramSaveOutcome $outcome): Response
    {
        switch ($outcome->getKind()) {
            case ProgramSaveOutcome::SAVED:
            case ProgramSaveOutcome::UNDONE:
                // createWrites() set the answer.
                return $this->response;
            case ProgramSaveOutcome::GROUP_BUSY:
                $this->response->setError('Another save of this program\'s collaborator group is still running. Send this one again.', 409);

                throw new RestException('Another save of this program\'s collaborator group is still running. Send this one again.', ['type' => 'GROUP_BUSY', 'groupId' => $outcome->getGroupId()], 409); /* phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the message is escaped. The rest is a previous exception, a code or context data, never echoed as HTML. */
            case ProgramSaveOutcome::GROUP_LOCK_UNREADABLE:
                // The binding or the service logged what it could not read, with the group id when there was one.
                $this->response->setError('The collaborator group could not be locked, so nothing was created.', 500);

                throw new RestException('The collaborator group could not be locked, so nothing was created.', ['type' => 'GROUP_LOCK_UNREADABLE'], 500);
            default:
                // A create takes no program lock and its guard throws its own refusals, so nothing else comes back.
                throw new \LogicException(\esc_html(sprintf('A program create came back with %s, which it never asks for.', $outcome->getKind())));
        }
    }

    /**
     * Kept for callers that still run it. It does nothing: ProgramSaveService
     * reads the group this create binds and runs the readiness check inside
     * getResponse(), once it holds the group.
     */
    public function prepareToSave(Request $request): void
    {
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
            // Customer filters belong to Plus. Saving a program stays open to
            // every plan, so the gate applies only when the request sets them.
            ...$this->capabilityMiddleware->whenFieldFilled($request, 'engagementFilters', Capabilities::CustomerSuppressionFilters),
            // An action from a higher plan, such as binding the winning
            // collaborator to the customer for life, is refused when this
            // save turns it on. One the program already runs is not, so a
            // program that moved down a plan can still be saved.
            $this->capabilityMiddleware->forChoices(fn(Request $request): array => $this->chosenActions->newlyChosen($request, null)),
            $this->createAuthMiddlewareFromCurrentContext(ActionTypes::Create, Program::class),
            new ValidationMiddleware($this),
            // Every record this request names must exist in the caller's scope.
            $this->references->forSubject(Program::class, [
                'collaboratorIds' => $this->collaborators,
            ]),
            new ValidationMiddleware($this->getIncentiveValidations(self::textOrEmpty($request->getParam('incentiveType')))),
            new ValidationMiddleware($this->getIncentiveResolverValidations(self::textOrEmpty($request->getParam('incentiveResolverType')))),
            new ValidationMiddleware($this->getEngagementTypeResolverValidations(is_array($request->getParam('engagementTypes')) ? $request->getParam('engagementTypes') : [])),
        ];
    }

    /**
     * @inheritDoc
     */
    public function getInterceptors(Request $request, Response $response): array
    {
        // The route raises its own event inside its lock and unit of work.
        return [$this->responseNormalizerInterceptor, $this->opportunityIdResponseInterceptor];
    }
}
