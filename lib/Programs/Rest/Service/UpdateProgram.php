<?php

namespace Siren\Programs\Rest\Service;

use Siren\Programs\Core\Interfaces\SaleRuleProvider;
use Siren\Programs\Core\Services\MoneyFlips;
use Siren\Programs\Service\Rest\Services\SaleRuleFields;
use Siren\Programs\Core\Datastores\ProgramEngagementTypes\Interfaces\ProgramEngagementTypeDatastore;
use Siren\Programs\Core\Models\ProgramEngagementType;
use Siren\Programs\Core\Interfaces\ProgramStatusProvider;
use Siren\Programs\Rest\Service\Middlewares\ProgramReadyForLiveMiddlewareFactory;
use Siren\Validations\Core\IsStoredAmount;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Core\Service\Middlewares\ReferencedRecordsMiddlewareFactory;
use Siren\Programs\Service\Rest\Services\ValidatesProgramFields;
use Siren\Programs\Service\Handlers\Interceptors\SaveProgramSetupProgress;
use Siren\Validations\Core\IsListOf;
use Siren\Validations\Core\IsOneOf;
use Siren\Validations\Core\IsWholeNumber;
use Siren\Validations\Core\Limits;
use Siren\Core\Core\Services\CurrentMemberId;
use Siren\Core\Interfaces\UnitOfWork;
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
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Rest\Enums\BasicTypes;
use Siren\Vendor\PHPNomad\Rest\Factories\ValidationSet;
use Siren\Vendor\PHPNomad\Rest\Exceptions\RestException;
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
use Siren\Programs\Core\Exceptions\ProgramSaveBusyException;
use Siren\Programs\Core\Interfaces\CollaboratorGroupSaveLock;
use Siren\Programs\Core\Interfaces\ProgramSaveLock;
use Siren\Programs\Service\Services\ProgramBoundGroup;
use Siren\Programs\Core\Models\Program;
use Siren\Programs\Core\Models\ProgramStatusRead;
use Siren\Programs\Rest\Service\Middlewares\ProgramReadyForLiveMiddleware;
use Siren\Programs\Rest\Service\Middlewares\ProgramReadyForLiveGuard;
use Siren\Programs\Core\Exceptions\ProgramNotReadyException;
use Siren\Programs\Core\Exceptions\ProgramStatusNotAllowedException;
use Siren\Programs\Core\Models\ProgramSave;
use Siren\Programs\Core\Models\ProgramSaveOutcome;
use Siren\Programs\Service\Services\ProgramSaveService;
use Siren\Core\Support\LoggableThrowable;
use Siren\Programs\Service\Services\ProgramStatusGuard;
use Siren\Programs\Service\Services\ProgramStatusWriter;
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
use Siren\Programs\Core\Events\ProgramSettingsChanged;
use Siren\Programs\Service\Services\ProgramSettingsSnapshot;
use Siren\Users\Core\Enums\Capabilities;
use Siren\Users\Service\Middleware\RequiresCapabilityMiddlewareFactory;

/**
 * PUT /programs/{id}. Saves one program's fields, status and settings.
 *
 * The save holds the program from ProgramStatusGuard's read to the end of its
 * writes, so no other save can change what the guard read in between. Its
 * settings are written by listeners of ProgramActionEvent, so the lock has to
 * cover those listeners too, and on Siren Cloud the commit as well. A route
 * marked RunsInUnitOfWork runs inside the platform's unit, where a lock row
 * can't be taken (see ProgramSaveLock). So this route is not marked, and
 * getResponse() hands the save to ProgramSaveService, which owns the order
 * every program status save shares. The route says only what is its own,
 * through ProgramSave, and turns the ProgramSaveOutcome into its answer:
 *
 * 1. The route holds the program with ProgramSaveLock::run() around the
 *    whole save, so a lock row it can't read is logged with the failure that
 *    says why, and answered 500 with context
 *    `['type' => 'PROGRAM_LOCK_UNREADABLE']`. ProgramSaveBusyException is
 *    answered 409 with context `['type' => 'PROGRAM_BUSY']`. The service's
 *    own take of the program is then re-entrant.
 * 2. Inside it, the service holds the group ProgramBoundGroup::forSave()
 *    names for the request, when the route has a group lock. A held group is
 *    answered 409 with context `['type' => 'GROUP_BUSY', 'groupId' => <id>]`,
 *    and a binding or a lock row that can't be read 500 with context
 *    `['type' => 'GROUP_LOCK_UNREADABLE']`. The program lock always comes
 *    first, the group lock second.
 * 3. Inside both, before any unit of work opens, the guard, through
 *    ProgramReadyForLiveMiddleware::check() (ProgramReadyForLiveGuard), which
 *    answers the guard's refusals. What another request wrote while this one
 *    read stays written when this save is refused.
 * 4. Then the service's unit of work, saved only when the writes and the
 *    finish step answer below 400 (commitWhen()). Inside it the settings
 *    snapshot is taken first (beforeWrites()), on either platform, so it
 *    holds the status the guard read. Then, with a unit active, as on Siren
 *    Cloud, ProgramStatusWriter::write() with the read and the status to save
 *    (the stored one when the request sends none), then the other fields and
 *    ProgramActionEvent, built with the read's everLive() as `liveBefore`,
 *    whose listeners write the settings. With no unit active, as on
 *    WordPress, the fields and ProgramActionEvent come first and the status
 *    write last. A write that fails before the status write leaves the
 *    status and the `notYetLive` mark as the guard read them, so a draft
 *    stays a draft and no go-live event goes out, since write() raises them
 *    only after its own writes. The fields written before the failure stay,
 *    as on any WordPress save that fails partway, and the request answers
 *    500. A status that moved after the guard read it is answered 409 with
 *    context `['type' => 'PROGRAM_STATUS_CHANGED']`.
 * 5. The finish step raises ProgramSettingsChanged and reads the program
 *    back for the answer. Then, when the saved status differs from the one
 *    the guard read, as when a save pauses, resumes, trashes or restores the
 *    program, the service raises ProgramStatusChanged, after
 *    ProgramSettingsChanged and inside both locks, as for a single DELETE
 *    and the bulk actions. It carries the read's status as the previous one
 *    and the read's everLive() as `wentLive`, so a draft's move sends no
 *    `program.status_changed`. A draft taken live is announced by
 *    ProgramWentLive. A move the unit undid is never reported. A status
 *    listener that fails after a WordPress save is logged and answered 500,
 *    with what was written left written.
 *
 * Webhooks on WordPress: `program.updated` is sent by a listener of
 * ProgramActionEvent (DispatchProgramUpdatedWebhook), which fires before the
 * status write. So a save that then answers 409 or 500 has still sent it.
 * That is the contract, not an oversight: on WordPress the settings and
 * fields written before the failure stay written, so the webhook describes a
 * change that did happen. The go-live and status webhooks come from the
 * status write and never go out for a write that didn't happen.
 * DispatchProgramUpdatedWebhook skips a response at 300 or above, but on
 * WordPress the event fires before the route knows its answer.
 *
 * Its interceptors keep only the response shaping. Every middleware still
 * runs first, outside the lock.
 *
 * The class must not implement RunsInUnitOfWork. A marked route runs inside
 * the platform's unit, so on Siren Cloud the lock row and the guard's read
 * would sit inside that transaction and stop nothing. UpdateProgramTest pins
 * the missing marker, and RunsRoutesAsAdmin fails any marked route that takes
 * a ProgramSaveLock or a CollaboratorGroupSaveLock.
 *
 * It takes ProgramSaveLock, CollaboratorGroupSaveLock, ProgramBoundGroup,
 * UnitOfWork, ProgramStatusGuard, ProgramStatusWriter, the bound
 * ProgramStatusProvider and ProgramReadyForLiveMiddlewareFactory as
 * constructor dependencies, asks the factory for the
 * ProgramReadyForLiveMiddleware it calls, and builds ProgramSaveService from
 * them for each save.
 *
 * @see \Siren\Programs\Core\Interfaces\ProgramSaveLock
 * @see \Siren\Programs\Service\Services\ProgramSaveService
 */
class UpdateProgram implements Controller, HasValidations, HasMiddleware, HasInterceptors
{
    //TODO: REFACTOR THIS AND CREATENEWPROGRAM SO THE CODE IS NOT REPEATED.
    use UpdateController;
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
    protected ProgramSettingsSnapshot $settings;

    /** The statuses an update may send. */
    protected ProgramStatusProvider $statuses;

    /** Builds the guard's middleware for the program this save holds. */
    protected ProgramReadyForLiveMiddlewareFactory $readiness;

    /**
     * The program's settings as they were before the save, read for the edit note.
     *
     * @var array<string, string>|null
     */
    protected ?array $settingsBefore = null;

    /** The program this request updates, once the middleware has read it. */
    protected ?int $programId = null;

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
        ProgramSettingsSnapshot $settings,
        protected ProgramSaveLock $lock,
        protected UnitOfWork $unitOfWork,
        protected ProgramStatusGuard $guard,
        protected ProgramStatusWriter $statusWriter,
        protected ?CurrentMemberId $member = null,
        // Last and optional, so a construction that predates the group lock still builds.
        // The container always supplies both. With none, the route holds no group.
        protected ?CollaboratorGroupSaveLock $groupLock = null,
        protected ?ProgramBoundGroup $boundGroup = null,
        // Optional for the same reason. The container supplies the bound status
        // list and the factory. Without them the route builds the defaults.
        ?ProgramStatusProvider $statuses = null,
        ?ProgramReadyForLiveMiddlewareFactory $readiness = null,
        protected ?ProgramEngagementTypeDatastore $programTriggers = null,
        // The sale rules, one boolean field each. The container supplies them.
        protected ?SaleRuleProvider $saleRules = null,
        protected ?MoneyFlips $flips = null
    )
    {
        $this->statuses = $statuses ?? new \Siren\Programs\Service\Providers\ProgramStatusProvider();
        $this->readiness = $readiness ?? new ProgramReadyForLiveMiddlewareFactory($guard, $logger);
        $this->settings = $settings;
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
        $event = new IncentiveValidationsInitiated($incentiveType, ActionTypes::Update);
        $this->event->broadcast($event);

        return $event->getValidations();
    }

    /**
     * @return ValidationSet[]
     */
    protected function getIncentiveResolverValidations(string $incentiveResolverType): array
    {
        $event = new IncentiveResolverValidationsInitiated($incentiveResolverType, ActionTypes::Update);
        $this->event->broadcast($event);

        return $event->getValidations();
    }

    /**
     * The currency the program being updated already pays in, or null when
     * the program cannot be read. The amount is then checked as money in
     * hundredths, and the update itself answers 404.
     */
    protected function currentUnits(Request $request): ?string
    {
        $id = IsWholeNumber::parse($request->getParam('id'));

        if ($id === null) {
            return null;
        }

        try {
            /** @var ProgramDatastore $datastore */
            $datastore = $this->datastore;
            /** @var Program $program */
            $program = $datastore->find($id);

            return $program->getUnits();
        } catch (DatastoreErrorException $e) {
            return null;
        }
    }

    /**
     * Builds the request-aware validation for the incentiveResolverType field.
     *
     * The strict registry check (IsAny of the registered resolver ids) rejects
     * programs persisted with a legacy/migrated resolver id such as 'percentage'
     * or 'flatRate' — even when the caller never touched the field and merely
     * echoed the stored value back, which froze editing on those programs. There
     * is no safe 1:1 mapping from those legacy ids to a modern winner-selection
     * resolver (mapping one would silently change payout behaviour), so instead
     * the current stored value is permitted as-is. Any value that DIFFERS from
     * the stored one must still be a registered resolver id.
     *
     * @param Request $request
     * @return ValidationSet[]
     */
    protected function getIncentiveResolverTypeValidations(Request $request): array
    {
        $allowed = $this->incentiveResolverStorageService->getKeys();

        /** @var ProgramDatastore $datastore */
        $datastore = $this->datastore;

        try {
            // This runs while the middleware list is built, before the id is
            // validated, so the id may be anything the route pattern allows.
            $id = IsWholeNumber::parse($request->getParam('id'));

            if ($id !== null) {
                /** @var Program $program */
                $program = $datastore->find($id);
                $current = $program->getIncentiveResolverType();

                if ($current !== '' && !in_array($current, $allowed, true)) {
                    $allowed[] = $current;
                }
            }
        } catch (RecordNotFoundException | DatastoreErrorException $e) {
            // RecordExistsMiddleware surfaces the 404; fall back to strict keys.
        }

        return [
            'incentiveResolverType' => (new ValidationSet())->addValidation(fn() => new IsOneOf($allowed)),
        ];
    }

    /**
     * @return ValidationSet[]
     */
    protected function getEngagementTypeResolverValidations(array $engagementTypes): array
    {
        $event = new EngagementTypeValidationsInitiated($engagementTypes, ActionTypes::Update);
        $this->event->broadcast($event);

        return $event->getValidations();
    }

    /**
     * @inheritDoc
     */
    public function getValidations(): array
    {
        // A fixed payout is in the currency the request names, or, when the
        // request leaves the currency alone, the one the program already has.
        $payoutLimit = fn(int $minimum) => (new IsStoredAmount(
            $this->currencyProviderService,
            fn(Request $request) => self::textOrEmpty($request->getParam('units')) ?: $this->currentUnits($request),
            $minimum
        ))->nullable();

        return array_merge($this->programFieldValidations(false, fn() => $this->allowedTriggers(), $payoutLimit), SaleRuleFields::validations($this->saleRules), [
            'id' => (new ValidationSet())->setRequired()->addValidation(fn() => new IsWholeNumber(1, Limits::MAX_SAFE_INTEGER)),
            'incentiveType' => (new ValidationSet())->addValidation(fn() => new IsOneOf($this->incentiveStorageService->getKeys())),
            // incentiveResolverType is validated request-aware in getMiddleware so
            // an unchanged legacy id (e.g. 'percentage', 'flatRate') can round-trip.
            // @see \Siren\Programs\Rest\Service\UpdateProgram::getIncentiveResolverTypeValidations
            'units' => (new ValidationSet())->addValidation(fn() => new IsOneOf($this->currencyProviderService->getCurrencyIdentifiers())),
            'status' => (new ValidationSet())->addValidation(fn() => new IsOneOf($this->statuses->getUpdateStatuses())),
            'setupProgress' => (new ValidationSet())->addValidation(fn() => (new IsListOf(
                fn($step) => in_array($step, SaveProgramSetupProgress::STEP_KEYS, true) ? [] : [['field' => '', 'message' => 'must be a step of the setup wizard']],
                50
            ))->nullable()),
        ]);
    }

    /**
     * The triggers this save may name: every active one, and an archived
     * event of the org's own only when the program already uses it. A
     * program can keep an event that was archived after it was set up, but
     * can't switch to one.
     *
     * @return list<string>
     */
    protected function allowedTriggers(): array
    {
        $strategies = $this->engagementStrategyProviderService->getAll();
        $active = ConfiguredTriggers::keys($strategies);
        $archived = array_diff(ConfiguredTriggers::keys($strategies, true), $active);

        if ($archived === [] || $this->programId === null || $this->programTriggers === null) {
            return $active;
        }

        try {
            $current = array_map(
                fn(ProgramEngagementType $trigger) => $trigger->getEngagementType(),
                $this->programTriggers->getProgramEngagementTypes($this->programId)
            );
        } catch (DatastoreErrorException $e) {
            return $active;
        }

        return array_merge($active, array_intersect($archived, $current));
    }

    /** @inheritDoc */
    protected function buildAttributes(Request $request): array
    {
        return $this->programFromRequestService->getProgramAttributes($request);
    }

    /**
     * Holds the program, runs the save through ProgramSaveService, and
     * answers as the class comment says.
     *
     * @inheritDoc
     */
    public function getResponse(Request $request): Response
    {
        $id = (int) $request->getParam('id');

        // The status the save moves to. The writes read the fields again, as they always have.
        $attributes = $this->buildAttributes($request);
        $requested = $attributes['status'] ?? null;
        $toStatus = is_string($requested) && $requested !== '' ? $requested : '';

        $save = ProgramSave::of($id, $toStatus, $toStatus === '' ? ['id' => $id] : ['id' => $id, 'status' => $toStatus])
            ->byActor($this->member?->get())
            ->beforeWrites(function (?int $programId): void {
                // What the program was, so the edit note can say what changed. Taken before the status write on either platform.
                $this->settingsBefore = $this->settings->take((int) $programId);
            })
            ->withWrites(
                fn(int $programId, ?ProgramStatusRead $read): int => $this->writeFields($request, $programId, $read, $attributes),
                fn(int $programId): int => $this->finishSave($programId)
            )
            ->commitWhen(fn(mixed $answer): bool => is_int($answer) && $answer < 400);

        // A route with no group lock holds no group, and reads nothing of the request to pick one.
        $save = $this->groupLock !== null && $this->boundGroup !== null
            ? $save->withGroupFrom($request->getParams())
            : $save->holdingNoGroup();

        $working = false;

        try {
            // Held here as well as in the service, whose take is then re-entrant, so a lock row that can't
            // be read is logged with the failure that says why.
            $outcome = $this->lock->run($id, function () use ($request, $id, $save, &$working): ProgramSaveOutcome {
                $working = true;

                return $this->saves($request, $id)->save($save);
            });
        } catch (ProgramSaveBusyException $e) {
            if ($working) {
                throw $e;
            }

            return $this->answer(ProgramSaveOutcome::programBusy($id));
        } catch (RecordNotFoundException $e) {
            if (!$working) {
                throw $e;
            }

            $this->response->setError('No record found with that ID.', 404);

            return $this->response;
        } catch (DatastoreErrorException $e) {
            if (!$working) {
                // The lock row could not be read or written, so nothing was saved.
                $this->logger->logException($e, sprintf('Could not read the save lock of program %d: %s', $id, $e->getMessage()), ['programId' => $id]);

                return $this->answer(ProgramSaveOutcome::programLockUnreadable($id));
            }

            // Thrown by a write while the program was held. The service undid its unit.
            $this->logger->logException($e);
            $this->response->setError('Something went wrong when trying to complete the request.', 500);

            return $this->response;
        }

        return $this->answer($outcome);
    }

    /**
     * The service for this save, built from what the route holds. It asks the
     * guard through ProgramReadyForLiveMiddleware, so a refusal is the
     * route's own answer.
     */
    protected function saves(Request $request, int $id): ProgramSaveService
    {
        return new ProgramSaveService(
            new ProgramReadyForLiveGuard($this->readyForLive($id), $request),
            $this->statusWriter,
            $this->logger,
            $this->lock,
            $this->groupLock,
            $this->boundGroup,
            $this->unitOfWork,
            $this->event,
            null,
            $this->flips
        );
    }

    /**
     * The route's answer to the save's outcome, as the editor redesign note's outcome table gives it.
     *
     * @throws RestException For every typed refusal.
     */
    protected function answer(ProgramSaveOutcome $outcome): Response
    {
        switch ($outcome->getKind()) {
            case ProgramSaveOutcome::SAVED:
            case ProgramSaveOutcome::UNDONE:
                // The writes or the finish step set the answer.
                return $this->response;
            case ProgramSaveOutcome::PROGRAM_BUSY:
                // The exception carries the type the editor reads. The response says the same in words.
                $this->response->setError('Another save of this program is still running. Reload the program and send your changes again.', 409);

                throw new RestException('Another save of this program is still running. Reload the program and send your changes again.', ['type' => 'PROGRAM_BUSY'], 409);
            case ProgramSaveOutcome::PROGRAM_LOCK_UNREADABLE:
                throw new RestException('The program could not be locked for saving, so nothing was saved.', ['type' => 'PROGRAM_LOCK_UNREADABLE'], 500);
            case ProgramSaveOutcome::GROUP_BUSY:
                throw new RestException('Another save of this program\'s collaborator group is still running. Send your changes again.', ['type' => 'GROUP_BUSY', 'groupId' => $outcome->getGroupId()], 409); /* phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the message is escaped. The rest is a previous exception, a code or context data, never echoed as HTML. */
            case ProgramSaveOutcome::GROUP_LOCK_UNREADABLE:
                throw new RestException(
                    \esc_html($outcome->getGroupId() === null
                        ? 'The program\'s collaborator group could not be read, so nothing was saved.'
                        : 'The program\'s collaborator group could not be locked, so nothing was saved.'),
                    ['type' => 'GROUP_LOCK_UNREADABLE'],
                    500
                );
            case ProgramSaveOutcome::PROGRAM_NOT_READY:
                throw new RestException(\esc_html((new ProgramNotReadyException($outcome->getMissing()))->getMessage()), ['type' => 'PROGRAM_NOT_READY', 'missing' => $outcome->getMissing()], 422); /* phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the message is escaped. The rest is a previous exception, a code or context data, never echoed as HTML. */
            case ProgramSaveOutcome::STATUS_NOT_ALLOWED:
                throw new RestException(\esc_html(ProgramStatusNotAllowedException::sentence($outcome->getFrom(), (string) $outcome->getTo())), ['type' => 'STATUS_NOT_ALLOWED', 'from' => $outcome->getFrom(), 'to' => $outcome->getTo()], 422); /* phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the message is escaped. The rest is a previous exception, a code or context data, never echoed as HTML. */
            case ProgramSaveOutcome::MISSING:
                $this->response->setError('No record found with that ID.', 404);

                return $this->response;
            case ProgramSaveOutcome::PROGRAM_READINESS_UNREADABLE:
                throw new RestException('The program could not be checked, so nothing was saved.', ['type' => 'PROGRAM_READINESS_UNREADABLE'], 500);
            case ProgramSaveOutcome::STATUS_REPORT_FAILED:
                // A status listener failed after every write stayed, as on WordPress. Answered as a failed write is.
                $failure = $outcome->getFailure();
                if ($failure !== null) {
                    $this->logger->logException(LoggableThrowable::exception($failure));
                }
                $this->response->setError('Something went wrong when trying to complete the request.', 500);

                return $this->response;
            default:
                // PROGRAM_STATUS_CHANGED, and LEFT_ALONE, which an update never asks for.
                throw new RestException('The program changed while this save was running. Reload it and send your changes again.', ['type' => 'PROGRAM_STATUS_CHANGED'], 409);
        }
    }

    /**
     * The route's own writes, inside the save's unit: the other fields, then
     * ProgramActionEvent, whose listeners write the settings. A 404 or a 500
     * is answered here and refused by the commit condition.
     *
     * @param array<string, mixed> $attributes What the route read of the request before the save.
     * @return int The status code the writes answer.
     */
    protected function writeFields(Request $request, int $id, ?ProgramStatusRead $read, array $attributes): int
    {
        try {
            // Updating a record when there's nothing to update throws an exception.
            // This ensures that the request continues even if nothing updates.
            if (!empty($attributes)) {
                $fields = $this->buildAttributes($request);
                unset($fields['status']);

                if (!empty($fields)) {
                    $this->datastore->update($id, $fields);
                }
            }

            // Its listeners write the settings. Where no transaction undoes a
            // half save, the status waits until they are done.
            $this->event->broadcast(new ProgramActionEvent(ActionTypes::Update, $request, $this->response, $read?->everLive() ?? true));
        } catch (RecordNotFoundException $e) {
            $this->response->setError('No record found with that ID.', 404);

            return 404;
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
            $this->response->setError('Something went wrong when trying to complete the request.', 500);

            return 500;
        }

        return 200;
    }

    /**
     * The save's finish step, after every write: ProgramSettingsChanged, then
     * the program read back for the answer.
     *
     * @return int The status code the finish step answers.
     */
    protected function finishSave(int $id): int
    {
        try {
            $this->event->broadcast($this->settingsChanged($id));

            // Fetch and return the updated record
            $record = $this->datastore->find($id);
            $this->response
                ->setJson($this->adapter->toArray($record))
                ->setStatus(200);
        } catch (RecordNotFoundException $e) {
            $this->response->setError('No record found with that ID.', 404);

            return 404;
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
            $this->response->setError('Something went wrong when trying to complete the request.', 500);

            return 500;
        }

        return 200;
    }

    /**
     * The guard's answer for this program, as the routes give it.
     */
    protected function readyForLive(int $id): ProgramReadyForLiveMiddleware
    {
        return $this->readiness->forProgram($id, $this->guard);
    }

    /** @inheritDoc */
    public function getEndpoint(): string
    {
        return $this->endpointBaseConfigProvider->getEndpointBase() . '/{id}';
    }

    /** @inheritDoc */
    public function getMiddleware(Request $request): array
    {
        $this->programId = IsWholeNumber::parse($request->getParam('id'));

        return [
            // Customer filters belong to Plus. Saving a program stays open to
            // every plan, so the gate applies only when the request sets them.
            ...$this->capabilityMiddleware->whenFieldFilled($request, 'engagementFilters', Capabilities::CustomerSuppressionFilters),
            // An action from a higher plan, such as binding the winning
            // collaborator to the customer for life, is refused when this
            // save turns it on. One the program already runs is not, so a
            // program that moved down a plan can still be saved.
            $this->capabilityMiddleware->forChoices(fn(Request $request): array => $this->chosenActions->newlyChosen($request, (int) $request->getParam('id'))),
            $this->createAuthMiddlewareFromCurrentContext(ActionTypes::Update, Program::class),
            new ValidationMiddleware($this),
            // Every record this request names must exist in the caller's scope.
            $this->references->forSubject(Program::class, [
                'collaboratorIds' => $this->collaborators,
            ]),
            new RecordExistsMiddleware($this->datastore, 'id'),
            new ValidationMiddleware($this->getIncentiveResolverTypeValidations($request)),
            new ValidationMiddleware($this->getIncentiveValidations(self::textOrEmpty($request->getParam('incentiveType')))),
            new ValidationMiddleware($this->getIncentiveResolverValidations(self::textOrEmpty($request->getParam('incentiveResolverType')))),
            new ValidationMiddleware($this->getEngagementTypeResolverValidations(is_array($request->getParam('engagementTypes')) ? $request->getParam('engagementTypes') : []))
        ];
    }

    /**
     * @inheritDoc
     */
    public function getInterceptors(Request $request, Response $response): array
    {
        // The route raises its own events inside its lock and unit of work.
        return [
            $this->responseNormalizerInterceptor,
            $this->opportunityIdResponseInterceptor
        ];
    }

    /**
     * What the save changed. When the program could not be read before or
     * after, there is nothing to compare, and the event holds two empty lists.
     */
    protected function settingsChanged(int $programId): ProgramSettingsChanged
    {
        $before = $this->settingsBefore;
        $this->settingsBefore = null;
        $after = $before === null ? null : $this->settings->take($programId);

        return $before === null || $after === null
            ? new ProgramSettingsChanged($programId, [], [])
            : new ProgramSettingsChanged($programId, $before, $after);
    }
}