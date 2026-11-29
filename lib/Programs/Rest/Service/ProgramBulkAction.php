<?php

namespace Siren\Programs\Rest\Service;

use Siren\Programs\Core\Services\MoneyFlips;
use Siren\Core\Core\Exceptions\BulkDeleteInterruptedException;
use Siren\Core\Core\Exceptions\DeletionBlockedException;
use Siren\Core\Core\Models\PermanentDeletePolicy;
use Siren\Core\Service\Middlewares\ReferencedRecordsMiddlewareFactory;
use Siren\Vendor\PHPNomad\Auth\Enums\ActionTypes;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Rest\Exceptions\RestException;
use Siren\Programs\Core\Exceptions\ProgramSaveBusyException;
use Siren\Programs\Core\Interfaces\CollaboratorGroupSaveLock;
use Siren\Programs\Core\Interfaces\ProgramSaveLock;
use Siren\Programs\Service\Services\ProgramBoundGroup;
use Siren\Programs\Service\Services\ProgramStatusGuard;
use Siren\Programs\Service\Services\ProgramStatusWriter;
use Siren\Vendor\PHPNomad\Auth\Interfaces\CurrentContextResolverStrategy;
use Siren\Vendor\PHPNomad\Auth\Services\AuthPolicyEvaluatorService;
use Siren\Vendor\PHPNomad\Auth\Traits\CanCreateAuthMiddlewareFromCurrentContext;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Http\Enums\Method;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Http\Interfaces\Response;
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
use Siren\Programs\Core\Models\ProgramSave;
use Siren\Programs\Core\Models\ProgramSaveOutcome;
use Siren\Programs\Service\Services\ProgramSaveService;
use Siren\Programs\Rest\Service\Providers\ProgramsServiceConfigurationProvider;
use Siren\Programs\Service\Rest\Events\ProgramActionEvent;
use Siren\Core\Core\Services\CurrentMemberId;
use Siren\Core\Service\Services\StatusBulkActionService;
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
 * Every status action goes through StatusBulkActionService::apply() with
 * ProgramStatusGuard::restoreTargetFor() as `$restoreStatusFor` and a
 * `$writeStatus` callback that, for one program at a time, hands a
 * status-only save to ProgramSaveService, which:
 *
 * 1. Holds it with ProgramSaveLock::run(). A program another save holds is
 *    skipped, and its id goes under `busy` in the response. A lock row that
 *    can't be read skips that program too: it is listed under `skipped` with
 *    reason `PROGRAM_UNREADABLE`, and the batch goes on with the next
 *    program.
 * 1a. For `activate` and `deactivate`, the moves that can take a draft live,
 *    holds the group ProgramBoundGroup::forSave() names for the program,
 *    when there is one, with CollaboratorGroupSaveLock::run() inside the
 *    program lock. A busy group skips the program, and its id goes under
 *    `busy`. The program lock always comes first. The other moves hold no
 *    group.
 * 2. Inside the locks, asks ProgramStatusGuard about the new status. A program
 *    the guard finds not ready is skipped and listed under `notReady`. A
 *    move the rules don't allow is skipped and listed under `skipped` with
 *    reason `STATUS_NOT_ALLOWED`. A guard or binding that can't read the
 *    program skips it with reason `PROGRAM_UNREADABLE`. Each
 *    `PROGRAM_UNREADABLE` skip is logged with the program id. A program that
 *    is gone is left out.
 * 3. Calls ProgramStatusWriter::write() with the read. False skips the
 *    program with reason `STATUS_CHANGED`. A write that throws is logged by
 *    the shared service and the program left out.
 * 4. Raises ProgramStatusChanged inside the locks, only for a real move,
 *    with the guard's read: its status as the previous one and its
 *    everLive() as `wentLive`, so a draft trashed, restored or taken live
 *    sends no `program.status_changed`.
 *
 * The route answers 200 with `success`, `affected`, `notReady`, `busy` and
 * `skipped`. `notReady` and `busy` hold program ids, and `skipped` holds
 * `{id, reason}` pairs in the order the ids were sent. Each list is empty
 * when none.
 *
 * `permanent_delete` holds every program of the batch with one
 * ProgramSaveLock::runAll() call, and runs StatusBulkActionService::apply()
 * for the delete inside it. runAll() waits only for the first program and
 * tries every later one once, so a batch of 500 can't outlive its first
 * lock before the delete starts, and a held program anywhere in the batch
 * answers at once. It takes no group lock, since deleting a dependent can't
 * break a cascade. So the
 * policy check that every program is in the trash and the deletes see the
 * same programs, and a restore can't land between the check and the delete.
 * Inside the locks it first drops each program's row this request cached
 * before taking them (ProgramStatusWriter::forgetCachedRow()), then asks
 * ProgramStatusWriter::stillHolds() for each, a read that skips the cache,
 * since on Siren Cloud another request can write a stale row back into it.
 * A program another request restored while this one waited is not in the
 * trash, and the batch is refused with the shared service's sentence.
 * The shared service is unchanged for other records. The delete stays all or
 * nothing: when any program is held by another save, nothing is deleted and
 * the route answers 409 with context
 * `['type' => 'PROGRAM_BUSY', 'programIds' => [<id>]]`, the id
 * ProgramSaveBusyException::getProgramId() names. A DatastoreErrorException from the lock deletes nothing
 * either: it is logged once with the program id and answered 500.
 *
 * A status listener that fails after the move, as on WordPress, leaves the
 * program moved. The route keeps that failure under the program's id, and
 * the `$afterStatusWrite` callback throws it for that program alone and
 * clears it, so the shared service logs it. A moved program stays counted
 * in `affected`, except for a restore, which the shared service counts
 * after its callback.
 *
 * Its EventInterceptor raises ProgramActionEvent with `$bulk` true, so a
 * listener can tell it from a single save without reading `ids`, and every
 * settings writer and binder, which acts only on isSingleSave(), leaves the
 * programs' settings alone whatever else the bulk request carries.
 *
 * It takes ProgramSaveLock, CollaboratorGroupSaveLock, ProgramBoundGroup,
 * ProgramStatusGuard and ProgramStatusWriter as constructor dependencies, and
 * builds ProgramSaveService from them.
 *
 * @see \Siren\Programs\Service\Services\ProgramSaveService
 *
 * @see \Siren\Programs\Rest\Service\DeleteProgram For single-item delete (with two-stage behavior)
 * @see \Siren\Programs\Rest\Service\UpdateProgram For single-item update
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
    protected StatusBulkActionService $statusBulkActions;
    protected ResponseNormalizerInterceptor $responseNormalizerInterceptor;
    protected OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor;

    protected ReferencedRecordsMiddlewareFactory $references;

    public function __construct(
        Response                             $response,
        ProgramsServiceConfigurationProvider $config,
        ProgramDatastore                     $datastore,
        StatusBulkActionService              $statusBulkActions,
        EventStrategy                        $event,
        AuthPolicyEvaluatorService           $authPolicyEvaluatorService,
        CurrentContextResolverStrategy       $currentContextResolverStrategy,
        ResponseNormalizerInterceptor $responseNormalizerInterceptor,
        OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor,
        ReferencedRecordsMiddlewareFactory $references,
        protected ProgramSaveLock $lock,
        protected ProgramStatusGuard $guard,
        protected ProgramStatusWriter $statusWriter,
        protected LoggerStrategy $logger,
        protected ?CurrentMemberId $member = null,
        // Last and optional, so a construction that predates the group lock still builds.
        // The container always supplies both. With none, the route holds no group.
        protected ?CollaboratorGroupSaveLock $groupLock = null,
        protected ?ProgramBoundGroup $boundGroup = null,
        protected ?MoneyFlips $flips = null
    ) {
        $this->references = $references;
        $this->authPolicyEvaluatorService = $authPolicyEvaluatorService;
        $this->event = $event;
        $this->response = $response;
        $this->endpointBaseConfigProvider = $config;
        $this->datastore = $datastore;
        $this->statusBulkActions = $statusBulkActions;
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
        $action = (string) $request->getParam('action');
        $ids = $request->getParam('ids') ?? [];

        /** @var list<int> $notReady */
        $notReady = [];
        /** @var list<int> $busy */
        $busy = [];
        /** @var list<array{id: int, reason: string}> $skipped */
        $skipped = [];
        /** @var array<int, DatastoreErrorException> $reports A status listener's failure for each program it failed on, until $afterStatusWrite throws it. */
        $reports = [];

        $holdsGroup = in_array($action, ['activate', 'deactivate'], true);
        $saves = $this->saves();

        $writeStatus = function (int $id, string $status) use (&$notReady, &$busy, &$skipped, &$reports, $holdsGroup, $saves): bool {
            $save = ProgramSave::of($id, $status, ['status' => $status])->byActor($this->member?->get());

            // A write that throws comes back as a throw, for the shared service to log and leave out.
            $outcome = $saves->save($holdsGroup ? $save : $save->holdingNoGroup());

            switch ($outcome->getKind()) {
                case ProgramSaveOutcome::SAVED:
                    return true;
                case ProgramSaveOutcome::STATUS_REPORT_FAILED:
                    // The program moved and stays moved. $afterStatusWrite throws the failure for this program alone.
                    $failure = $outcome->getFailure();
                    if ($failure instanceof DatastoreErrorException) {
                        $reports[$id] = $failure;
                    }

                    return true;
                case ProgramSaveOutcome::PROGRAM_BUSY:
                case ProgramSaveOutcome::GROUP_BUSY:
                    $busy[] = $id;

                    return false;
                case ProgramSaveOutcome::PROGRAM_NOT_READY:
                    $notReady[] = $id;

                    return false;
                case ProgramSaveOutcome::STATUS_NOT_ALLOWED:
                    $skipped[] = ['id' => $id, 'reason' => 'STATUS_NOT_ALLOWED'];

                    return false;
                case ProgramSaveOutcome::PROGRAM_STATUS_CHANGED:
                    $skipped[] = ['id' => $id, 'reason' => 'STATUS_CHANGED'];

                    return false;
                case ProgramSaveOutcome::PROGRAM_LOCK_UNREADABLE:
                case ProgramSaveOutcome::GROUP_LOCK_UNREADABLE:
                case ProgramSaveOutcome::PROGRAM_READINESS_UNREADABLE:
                    // The lock layer, the binding or the guard logged what it could not read. This line says the batch went on.
                    $this->logger->error(sprintf('Could not hold or read program %d to move it to %s, so it was skipped.', $id, $status), ['programId' => $id]);
                    $skipped[] = ['id' => $id, 'reason' => 'PROGRAM_UNREADABLE'];

                    return false;
                default:
                    // MISSING: a program that is gone is left out silently, as the shared service leaves it out.
                    return false;
            }
        };

        try {
            if ($action === 'permanent_delete') {
                // Held together, so a restore can't land between the trash check and the delete.
                $held = array_values(array_map('intval', $ids));
                $affected = $this->lock->runAll($held, function () use ($action, $ids, &$reports, $writeStatus, $held): int {
                    // The trash check reads each program as the database holds it now, not as this request cached it before the lock.
                    foreach ($held as $id) {
                        $this->statusWriter->forgetCachedRow($id);
                    }

                    // A purge is permanent, so it decides from a read that skips the cache, which another request can refill.
                    $this->assertStillInTheTrash($held);

                    return $this->applyAction($action, $ids, $reports, $writeStatus);
                });
            } else {
                $affected = $this->applyAction($action, $ids, $reports, $writeStatus);
            }
        } catch (DeletionBlockedException $e) {
            // Nothing was deleted. The message says which records are in the
            // way and why.
            $this->response->setError($e->getMessage(), 409);
            return $this->response;
        } catch (BulkDeleteInterruptedException $e) {
            // The run stopped partway. The message names who was deleted,
            // who failed and who was not tried.
            $this->response->setError($e->getMessage(), 422);
            return $this->response;
        } catch (ProgramSaveBusyException $e) {
            throw new RestException(
                'Another save of a program in this batch is still running, so nothing was deleted. Try again.',
                ['type' => 'PROGRAM_BUSY', 'programIds' => [$e->getProgramId()]], /* phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the message is escaped. The rest is a previous exception, a code or context data, never echoed as HTML. */
                409
            );
        } catch (DatastoreErrorException $e) {
            // A lock row could not be read or written, so nothing was deleted.
            $this->logger->logException($e, sprintf('Could not read the save lock of programs %s: %s', implode(', ', array_map('intval', $ids)), $e->getMessage()), ['programIds' => array_map('intval', $ids)]);

            throw new RestException('The programs could not be locked, so nothing was deleted.', ['type' => 'PROGRAM_LOCK_UNREADABLE'], 500);
        }

        $this->response->setJson([
            'success' => true,
            'affected' => $affected,
            'notReady' => $notReady,
            'busy' => $busy,
            'skipped' => $skipped,
        ])->setStatus(200);

        return $this->response;
    }

    /**
     * The service for each program's move, built from what the route holds.
     * A move has no writes of its own, so it opens no unit of work.
     */
    protected function saves(): ProgramSaveService
    {
        return new ProgramSaveService(
            $this->guard,
            $this->statusWriter,
            $this->logger,
            $this->lock,
            $this->groupLock,
            $this->boundGroup,
            null,
            $this->event,
            null,
            $this->flips
        );
    }

    /**
     * Refuses the purge when the database no longer holds a program of the
     * batch in the trash, read through ProgramStatusWriter::stillHolds(),
     * which skips the cache. Inside the program locks no save can move a
     * program out of the trash after this read. A program that is gone is
     * left to the shared service, which skips it.
     *
     * @param list<int> $held
     * @throws DeletionBlockedException When a program of the batch is out of the trash.
     * @throws DatastoreErrorException When a status can't be read.
     */
    protected function assertStillInTheTrash(array $held): void
    {
        $notTrashed = [];

        foreach ($held as $id) {
            if ($this->statusWriter->stillHolds($id, self::ACTION_STATUS_MAP['delete'])) {
                continue;
            }

            try {
                $record = $this->datastore->find($id);
            } catch (RecordNotFoundException $e) {
                // Gone already: the shared service skips a missing program.
                continue;
            }

            // Named as StatusBulkActionService names it.
            $name = method_exists($record, 'getName') ? trim((string) $record->getName()) : '';
            $notTrashed[] = $name !== '' ? $name : '#' . $id;
        }

        if ($notTrashed !== []) {
            throw new DeletionBlockedException(\esc_html(sprintf(
                'Nothing was deleted. Move %s to the trash before deleting permanently: %s.',
                count($notTrashed) === 1 ? 'this program' : 'these programs',
                implode(', ', $notTrashed)
            )));
        }
    }

    /**
     * Runs the shared service for the action.
     *
     * @param array<int|string> $ids
     * @param array<int, DatastoreErrorException> $reports
     */
    protected function applyAction(string $action, array $ids, array &$reports, callable $writeStatus): int
    {
        return $this->statusBulkActions->apply(
            $this->datastore,
            $action,
            $ids,
            self::ACTION_STATUS_MAP,
            ['permanent_delete'],
            new PermanentDeletePolicy('program', [self::ACTION_STATUS_MAP['delete']], Program::class),
            function (int $id) use (&$reports): void {
                // ProgramSaveService raised ProgramStatusChanged inside the program's lock. Only a listener's failure is left to hand on.
                if (!isset($reports[$id])) {
                    return;
                }

                $failure = $reports[$id];
                unset($reports[$id]);

                throw $failure;
            },
            fn(int $id): string => $this->guard->restoreTargetFor($id),
            $writeStatus
        );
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
            // Caps the list, and keeps only ids that exist in the caller's scope.
            $this->references->forBulkIds($this->datastore),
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
            new EventInterceptor(fn() => new ProgramActionEvent($authType, $request, $response, true, true), $this->event), $this->responseNormalizerInterceptor, $this->opportunityIdResponseInterceptor
        ];
    }
}
