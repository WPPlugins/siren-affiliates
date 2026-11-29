<?php

namespace Siren\Programs\Service\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Logger\Enums\LoggerLevel;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Rest\Exceptions\RestException;
use Siren\Core\Interfaces\UnitOfWork;
use Siren\Programs\Core\Datastores\Program\Interfaces\ProgramDatastore;
use Siren\Programs\Core\Events\ProgramStatusChanged;
use Siren\Programs\Core\Exceptions\CollaboratorGroupBusyException;
use Siren\Programs\Core\Exceptions\ProgramNotReadyException;
use Siren\Programs\Core\Exceptions\ProgramSaveBusyException;
use Siren\Programs\Core\Exceptions\ProgramStatusNotAllowedException;
use Siren\Programs\Core\Interfaces\CollaboratorGroupSaveLock;
use Siren\Programs\Core\Interfaces\ProgramSaveLock;
use Siren\Programs\Core\Models\MoneyAssumption;
use Siren\Programs\Core\Models\MoneyBefore;
use Siren\Programs\Core\Models\Program;
use Siren\Programs\Core\Models\ProgramSave;
use Siren\Programs\Core\Models\ProgramSaveOutcome;
use Siren\Programs\Core\Models\ProgramStatusRead;
use Siren\Programs\Core\Services\MoneyFlips;
use Siren\Programs\Core\Services\ProgramStatusTransitions;

/**
 * Owns the save sequence of a program's status: hold the program, hold its
 * collaborator group, ask the guard, write in the platform's order, and
 * report the move. UpdateProgram, CreateNewProgram, ProgramBulkAction,
 * RecipeDraftGoLive and DeleteProgram's first DELETE call it, so every one of
 * them gets the same order, the same guard and the same events. Each caller
 * says only what differs on purpose, through ProgramSave, and turns the
 * ProgramSaveOutcome into its own answer.
 *
 * save() runs, in order:
 *
 * 1. For a stored program, ProgramSaveLock::run(). A create holds no program
 *    lock. ProgramSaveBusyException comes back as PROGRAM_BUSY, and a lock row
 *    that can't be read as PROGRAM_LOCK_UNREADABLE. LockedProgramSaves logs
 *    that failure with the program id, so the service does not log it again.
 *    The lock is re-entrant, so a caller that already holds the program, as
 *    DeleteProgram does while it picks trash or purge, takes it once.
 * 2. Inside it, when the save holds a group, ProgramBoundGroup::forSave() with
 *    ProgramSave::getGroupParams(), and when that names a group,
 *    CollaboratorGroupSaveLock::run(). CollaboratorGroupBusyException comes
 *    back as GROUP_BUSY with the group id. A binding that can't be read comes
 *    back as GROUP_LOCK_UNREADABLE, and ProgramBoundGroup has logged it. A
 *    group lock row that can't be read comes back as GROUP_LOCK_UNREADABLE
 *    too, logged here once with the program id and the group id, since
 *    LockedCollaboratorGroupSaves does not log it. The program lock always
 *    comes first.
 * 3. Inside the locks, before any unit of work opens,
 *    ProgramStatusGuard::assertCanSave() with ProgramSave::getGuardParams(),
 *    for every save, a create included. For a stored program the service
 *    first drops the row this request cached, through
 *    ProgramStatusWriter::forgetCachedRow(), since every caller reads the
 *    program before it takes the locks (a route's middleware,
 *    RecipeDraftGoLive::storedStatus(), StatusBulkActionService's read of the
 *    status before). So the guard and readiness judge the program as the
 *    database holds it once held, and a save another request committed while
 *    this one waited is seen. Readiness reads the program's engagement types,
 *    incentive arguments and bound group id first inside the locks, and
 *    CascadeGroupReadinessCheck drops the bound group's cached row before it
 *    reads the group. Its refusals come back as
 *    PROGRAM_NOT_READY, STATUS_NOT_ALLOWED, MISSING and
 *    PROGRAM_READINESS_UNREADABLE, named as the routes' context types. A
 *    stored status other than ProgramSave::getRequiredFrom() comes back as
 *    LEFT_ALONE. So does a PROGRAM_NOT_READY or STATUS_NOT_ALLOWED refusal of
 *    a save with getRequiredFrom() when ProgramDatastore::find(), read inside
 *    the locks after ProgramStatusWriter::forgetCachedRow() drops the row
 *    this request cached, finds another status: another save moved the program while
 *    this one waited, and the refusal is about a program this save no longer
 *    wants. That read failing comes back as MISSING for a program that is
 *    gone, and as PROGRAM_READINESS_UNREADABLE, logged here once with the
 *    program id, for any other datastore error.
 * 4. When the save has writes, UnitOfWork::run() around everything after the
 *    guard, saving only when the save comes back SAVED. Without writes, the
 *    status write runs in ProgramStatusWriter's own unit.
 * 5. ProgramSave::getBefore(), first inside the unit on either platform, so
 *    UpdateProgram's settings snapshot reads the status the guard read.
 * 6. The writes. For a stored program, ProgramStatusWriter::write() with the
 *    guard's read comes first where a unit of work is active, as on Siren
 *    Cloud, and after the caller's writes where none is, as on WordPress. A
 *    false from write() comes back as PROGRAM_STATUS_CHANGED, and the unit
 *    is undone. For a create: the insert, then ProgramStatusWriter::created()
 *    for a draft, then the caller's writes, then created() for a live
 *    program, so a live program is announced only once everything is
 *    written.
 * 7. When the save has ProgramSave::getCommitWhen(), it is asked about what
 *    the caller's writes returned, right after them. A refusal comes back as
 *    UNDONE with that answer as its result: the unit is undone, the status is
 *    not written after them, the finish step does not run, and no
 *    ProgramStatusChanged goes out. A create refused there is undone as one
 *    that throws is (step 10).
 * 8. The finish step, after every write. It is asked about too, and a
 *    refusal comes back as UNDONE with its answer. On Siren Cloud the unit
 *    then undoes the status. On WordPress the status written before it
 *    stays, so step 9 still reports it.
 * 9. When the stored status moved and stays, and the save is reported,
 *    ProgramStatusChanged with the read's status as the previous one and the
 *    read's everLive() as `wentLive`, after the finish step and still inside
 *    both locks. So no route answers an error beside a move it undid. A save
 *    that leaves the status as it was raises none. When a listener throws a
 *    DatastoreErrorException and no unit of work is active, as after a
 *    status-only move the writer's own unit committed or on WordPress, every
 *    write stays, so the save comes back as STATUS_REPORT_FAILED carrying
 *    the throw and the finish step's result. The service does not log it.
 *    Each caller logs and answers it as it answers a failed listener today:
 *    DeleteProgram and UpdateProgram with their logged, untyped 500, and
 *    ProgramBulkAction by throwing it from its `$afterStatusWrite`, where
 *    the listener throws today. It keeps the failure keyed by program id
 *    and clears it once thrown, so only the program whose listener failed
 *    is answered so, so StatusBulkActionService logs it and
 *    counts the program for activate, deactivate and delete and leaves it
 *    out for restore. Inside an active unit the throw undoes the save and
 *    comes back.
 * 10. The unit saves only on SAVED. The locks are let go after it ends.
 *
 * **Money flips.** When the service holds MoneyFlips, a save that reaches
 * its writes takes the program's money verdict first, before the before step,
 * the status write or any of the caller's writes (MoneyFlips::beforeSource()),
 * and hands it back once everything is written and the finish step has
 * accepted (MoneyFlips::after()), before ProgramStatusChanged goes out. A
 * save that moved the program between paying money and not (units, or a move
 * out of or into draft or the trash) opens one flip or release sweep and
 * returns, so a big program never times the save out. A create has nothing to
 * read before it, so it hands back a verdict of no once the program and its
 * members are written. A save that is refused or undone opens nothing.
 *
 * A Throwable from inside the held work, the before step, the caller's
 * writes, the finish step, the insert, a status write, or a
 * ProgramStatusChanged listener (any throw inside an open unit, and any
 * throw but a DatastoreErrorException outside one), is not an outcome. It
 * comes back to the caller as it was thrown, a DatastoreErrorException included, after the
 * unit is undone: only a failure to take a lock or read the binding is a
 * *_LOCK_UNREADABLE answer. Where no unit of work undoes a create's insert,
 * a create that throws or is refused after its insert deletes the program it
 * inserted and did not announce, marking a live one unannounced first. A
 * Throwable that is not a datastore error is logged then as a warning naming
 * the program.
 *
 * Built by each caller with `new`, from the collaborators it already holds,
 * so no caller's constructor changes while PR 1086 is stacked on this
 * branch. That is why every collaborator after the logger is optional: the
 * callers hold different sets today. ProgramBulkAction holds no unit of
 * work and takes its group lock as optional, RecipeDraftGoLive holds no unit
 * of work or events, DeleteProgram no group lock or binding, and
 * CreateNewProgram no program lock. A save that needs one
 * that is missing is a programming error and throws \LogicException before
 * anything runs: a stored save with no program lock, a save with writes and
 * no unit of work, a reported save with no events, a save with
 * getRequiredFrom() or a create with no program datastore. A missing group lock or binding holds no group, as the callers'
 * own optional group lock does today.
 */
class ProgramSaveService
{
    public function __construct(
        protected ProgramStatusGuard $guard,
        protected ProgramStatusWriter $statusWriter,
        protected LoggerStrategy $logger,
        protected ?ProgramSaveLock $lock = null,
        protected ?CollaboratorGroupSaveLock $groupLock = null,
        protected ?ProgramBoundGroup $boundGroup = null,
        protected ?UnitOfWork $unitOfWork = null,
        protected ?EventStrategy $events = null,
        protected ?ProgramDatastore $programs = null,
        protected ?MoneyFlips $flips = null
    ) {
    }

    /**
     * Runs one save as the class comment says.
     *
     * @throws \LogicException When the save needs a collaborator this service was built without. Nothing ran.
     * @throws \Throwable Whatever the caller's writes, the finish step, the insert or a status write throw, as thrown, after the unit is undone, and for a create where no unit undoes it, after the unannounced program is deleted.
     */
    public function save(ProgramSave $save): ProgramSaveOutcome
    {
        $this->assertCollaborators($save);

        if ($save->isCreate()) {
            return $this->holdingGroup($save, null, fn(?int $groupId): ProgramSaveOutcome => $this->guarded($save, null, $groupId));
        }

        $programId = (int) $save->getProgramId();
        $lock = $this->lock;
        assert($lock !== null);
        $working = false;

        try {
            return $lock->run($programId, function () use ($save, $programId, &$working): ProgramSaveOutcome {
                $working = true;

                return $this->holdingGroup($save, $programId, fn(?int $groupId): ProgramSaveOutcome => $this->guarded($save, $programId, $groupId));
            });
        } catch (ProgramSaveBusyException $e) {
            if ($working) {
                throw $e;
            }

            return ProgramSaveOutcome::programBusy($programId);
        } catch (DatastoreErrorException $e) {
            if ($working) {
                throw $e;
            }

            // LockedProgramSaves logged the failed take with the program id.
            return ProgramSaveOutcome::programLockUnreadable($programId);
        }
    }

    /**
     * Refuses, before anything runs, a save that needs a collaborator this
     * service was built without.
     *
     * @throws \LogicException
     */
    protected function assertCollaborators(ProgramSave $save): void
    {
        $missing = [];

        if (!$save->isCreate() && $this->lock === null) {
            $missing[] = 'a ProgramSaveLock for a stored program';
        }

        if ($this->opensUnit($save) && $this->unitOfWork === null) {
            $missing[] = 'a UnitOfWork for the caller\'s writes';
        }

        if (!$save->isCreate() && $save->isReported() && $this->events === null) {
            $missing[] = 'an EventStrategy to report the move';
        }

        if (($save->isCreate() || $save->getRequiredFrom() !== null) && $this->programs === null) {
            $missing[] = $save->isCreate() ? 'a ProgramDatastore to undo the create' : 'a ProgramDatastore to read the status again';
        }

        if ($missing !== []) {
            throw new \LogicException(\esc_html('ProgramSaveService was built without ' . implode(', ', $missing) . '.'));
        }
    }

    /** Whether the save opens a unit of work of its own, for the caller's writes or its before step. */
    protected function opensUnit(ProgramSave $save): bool
    {
        return $save->getWrites() !== null || $save->getBefore() !== null;
    }

    /**
     * Runs the work holding the collaborator group the save binds, when it
     * holds one and the program names one.
     *
     * @param callable(?int): ProgramSaveOutcome $work Given the group id, or null when no group is held.
     */
    protected function holdingGroup(ProgramSave $save, ?int $programId, callable $work): ProgramSaveOutcome
    {
        if (!$save->holdsGroup() || $this->groupLock === null || $this->boundGroup === null) {
            return $work(null);
        }

        try {
            $groupId = $this->boundGroup->forSave($programId, $save->getGroupParams());
        } catch (DatastoreErrorException $e) {
            // ProgramBoundGroup logged the failed read with the program id.
            return ProgramSaveOutcome::groupLockUnreadable($programId, null);
        }

        if ($groupId === null) {
            return $work(null);
        }

        $working = false;

        try {
            return $this->groupLock->run($groupId, function () use ($work, $groupId, &$working): ProgramSaveOutcome {
                $working = true;

                return $work($groupId);
            });
        } catch (CollaboratorGroupBusyException $e) {
            if ($working) {
                throw $e;
            }

            return ProgramSaveOutcome::groupBusy($programId, $groupId);
        } catch (DatastoreErrorException $e) {
            if ($working) {
                throw $e;
            }

            // LockedCollaboratorGroupSaves does not log a failed take, so this is the one line for it.
            $this->logger->logException(
                $e,
                sprintf('Could not read or write the save lock on group %d for program %s, so nothing was saved: %s', $groupId, $programId ?? '(new)', $e->getMessage()),
                ['programId' => $programId, 'groupId' => $groupId]
            );

            return ProgramSaveOutcome::groupLockUnreadable($programId, $groupId);
        }
    }

    /**
     * Inside the locks: asks the guard, then runs the writes.
     */
    protected function guarded(ProgramSave $save, ?int $programId, ?int $groupId): ProgramSaveOutcome
    {
        if ($programId !== null) {
            // The caller read the program before the locks, and this request's cache keeps that read. Judge what the database holds now.
            $this->statusWriter->forgetCachedRow($programId);
        }

        try {
            $read = $this->guard->assertCanSave($programId, $save->getGuardParams());
        } catch (ProgramNotReadyException $e) {
            return $this->refused($save, $programId, $groupId, ProgramSaveOutcome::notReady($programId, $groupId, $e->getMissing()));
        } catch (ProgramStatusNotAllowedException $e) {
            return $this->refused($save, $programId, $groupId, ProgramSaveOutcome::notAllowed($programId, $groupId, $e->getFrom(), $e->getTo()));
        } catch (RecordNotFoundException $e) {
            return ProgramSaveOutcome::missing($programId, $groupId);
        } catch (DatastoreErrorException $e) {
            // The guard logged what it could not read with the program id.
            return ProgramSaveOutcome::readinessUnreadable($programId, $groupId);
        }

        if ($programId === null) {
            return $this->opensUnit($save)
                ? $this->inUnit(fn(): ProgramSaveOutcome => $this->create($save, $groupId))
                : $this->create($save, $groupId);
        }

        if ($read === null) {
            // The guard reads every stored program, so this is a guard that read nothing.
            $this->logger->error(sprintf('The status check of program %d read nothing, so nothing was saved.', $programId), ['programId' => $programId]);

            return ProgramSaveOutcome::readinessUnreadable($programId, $groupId);
        }

        if ($save->getRequiredFrom() !== null && $read->getStatus() !== $save->getRequiredFrom()) {
            return ProgramSaveOutcome::leftAlone($programId, $groupId, $read);
        }

        if (!$this->opensUnit($save)) {
            return $this->statusOnly($save, $programId, $groupId, $read);
        }

        return $this->inUnit(fn(): ProgramSaveOutcome => $this->stored($save, $programId, $groupId, $read));
    }

    /**
     * A not-ready or not-allowed refusal of a save that requires a status:
     * reads the stored status again, uncached, since another save may have
     * moved the program while this one waited, and the refusal is then about
     * a program this save no longer wants.
     */
    protected function refused(ProgramSave $save, ?int $programId, ?int $groupId, ProgramSaveOutcome $refusal): ProgramSaveOutcome
    {
        $required = $save->getRequiredFrom();

        if ($required === null || $programId === null || $this->programs === null) {
            return $refusal;
        }

        $this->statusWriter->forgetCachedRow($programId);

        try {
            $program = $this->programs->find($programId);

            if (!$program instanceof Program) {
                throw new DatastoreErrorException('The program datastore returned something that is not a program.');
            }
        } catch (RecordNotFoundException $e) {
            return ProgramSaveOutcome::missing($programId, $groupId);
        } catch (DatastoreErrorException $e) {
            $this->logger->logException(
                $e,
                sprintf('Could not read program %d again after its save was refused, so nothing was saved: %s', $programId, $e->getMessage()),
                ['programId' => $programId]
            );

            return ProgramSaveOutcome::readinessUnreadable($programId, $groupId);
        }

        return $program->getStatus() === $required ? $refusal : ProgramSaveOutcome::leftAlone($programId, $groupId, null);
    }

    /**
     * Runs the work in the save's own unit of work, which saves only a SAVED outcome.
     *
     * @param callable(): ProgramSaveOutcome $work
     */
    protected function inUnit(callable $work): ProgramSaveOutcome
    {
        $unit = $this->unitOfWork;
        assert($unit !== null);

        return $unit->run($work, fn(ProgramSaveOutcome $outcome): bool => $outcome->isSaved());
    }

    /**
     * A move with no writes of its own, in ProgramStatusWriter's own unit.
     */
    protected function statusOnly(ProgramSave $save, int $programId, ?int $groupId, ProgramStatusRead $read): ProgramSaveOutcome
    {
        $to = $this->targetOf($save, $read);
        $money = $this->flips?->beforeSource(MoneyAssumption::withoutProgram($programId));

        if (!$this->statusWriter->write($programId, $read, $to, $save->getActorId())) {
            return ProgramSaveOutcome::statusChanged($programId, $groupId, $read);
        }

        $this->flipped($money);

        return $this->reported($save, $programId, $groupId, $read, $to, null) ?? ProgramSaveOutcome::saved($programId, $groupId, $read, null);
    }

    /**
     * A stored program's save with the caller's writes, inside the save's unit.
     */
    protected function stored(ProgramSave $save, int $programId, ?int $groupId, ProgramStatusRead $read): ProgramSaveOutcome
    {
        $unit = $this->unitOfWork;
        assert($unit !== null);
        $to = $this->targetOf($save, $read);
        $statusFirst = $unit->isActive();
        $money = $this->flips?->beforeSource(MoneyAssumption::withoutProgram($programId));

        $before = $save->getBefore();
        if ($before !== null) {
            $before($programId, $read);
        }

        if ($statusFirst && !$this->statusWriter->write($programId, $read, $to, $save->getActorId())) {
            return ProgramSaveOutcome::statusChanged($programId, $groupId, $read);
        }

        $writes = $save->getWrites();
        $answer = $writes !== null ? $writes($programId, $read) : null;

        if (!$this->commits($save, $writes !== null, $answer)) {
            return ProgramSaveOutcome::undone($programId, $groupId, $read, $answer);
        }

        if (!$statusFirst && !$this->statusWriter->write($programId, $read, $to, $save->getActorId())) {
            return ProgramSaveOutcome::statusChanged($programId, $groupId, $read);
        }

        $finish = $save->getFinish();
        $result = $finish !== null ? $finish($programId, $read) : null;

        if (!$this->commits($save, $finish !== null, $result)) {
            // On Siren Cloud the unit undoes the status. On WordPress it stays written, so it is reported.
            if (!$unit->isActive()) {
                $failed = $this->reported($save, $programId, $groupId, $read, $to, $result);

                if ($failed !== null) {
                    return $failed;
                }
            }

            return ProgramSaveOutcome::undone($programId, $groupId, $read, $result);
        }

        $this->flipped($money);

        return $this->reported($save, $programId, $groupId, $read, $to, $result) ?? ProgramSaveOutcome::saved($programId, $groupId, $read, $result);
    }

    /**
     * A create: the insert, a draft's mark, the caller's writes, a live
     * program's record, then the finish step. Where no unit of work undoes
     * the insert, a create that throws or is refused before it is finished
     * deletes the program it inserted.
     */
    protected function create(ProgramSave $save, ?int $groupId): ProgramSaveOutcome
    {
        $status = $save->getToStatus();
        $actor = $save->getActorId();
        $unfinished = null;

        try {
            $before = $save->getBefore();
            if ($before !== null) {
                $before(null, null);
            }

            $insert = $save->getInsert();
            assert($insert !== null);
            $record = $insert();
            $unfinished = $this->insertedId($record);

            if (!$record instanceof Program) {
                throw new DatastoreErrorException('The program datastore returned something that is not a program.');
            }

            $programId = $record->getId();

            if ($status === ProgramStatusTransitions::DRAFT) {
                // The mark first, so a draft deleted after a later failure is never announced.
                $this->statusWriter->created($programId, $status, $actor);
            }

            $writes = $save->getWrites();
            $answer = $writes !== null ? $writes($programId, null) : null;

            if (!$this->commits($save, $writes !== null, $answer)) {
                $this->abandon($unfinished, $status);

                return ProgramSaveOutcome::undone($programId, $groupId, null, $answer);
            }

            if ($status !== ProgramStatusTransitions::DRAFT) {
                // Recorded last, which announces it, so a live program is announced only once everything is written.
                $this->statusWriter->created($programId, $status, $actor);
            }

            // From here the program is finished, and a live one is announced, so a later failure never deletes it.
            $unfinished = null;

            $finish = $save->getFinish();
            $result = $finish !== null ? $finish($programId, null) : null;

            if (!$this->commits($save, $finish !== null, $result)) {
                return ProgramSaveOutcome::undone($programId, $groupId, null, $result);
            }

            // A create has nothing to read before it: the program did not pay anyone until now.
            $this->flipped($this->flips !== null ? MoneyBefore::source(false, MoneyAssumption::withoutProgram($programId)) : null);

            return ProgramSaveOutcome::saved($programId, $groupId, null, $result);
        } catch (\Throwable $e) {
            if ($unfinished !== null && !$e instanceof DatastoreErrorException && !$this->unitActive()) {
                $this->logUndone($e, $unfinished);
            }

            $this->abandon($unfinished, $status);

            throw $e;
        }
    }

    /**
     * Hands the money verdict taken before the writes back to MoneyFlips, which
     * opens a sweep when the program started or stopped paying money.
     *
     * @throws DatastoreErrorException
     */
    protected function flipped(?MoneyBefore $before): void
    {
        if ($before !== null && $this->flips !== null) {
            $this->flips->after($before);
        }
    }

    /**
     * Whether the caller's commit condition accepts what a step answered. A
     * step that did not run, or a save with no condition, always does.
     */
    protected function commits(ProgramSave $save, bool $ran, mixed $answer): bool
    {
        $condition = $save->getCommitWhen();

        return !$ran || $condition === null || $condition($answer);
    }

    /**
     * Raises ProgramStatusChanged for a reported move that changed the status.
     *
     * @return ProgramSaveOutcome|null STATUS_REPORT_FAILED when a listener threw a datastore error and no unit of work is open to undo the save, else null.
     * @throws \Throwable A listener's throw inside an open unit, and any throw but a datastore error outside one.
     */
    protected function reported(ProgramSave $save, int $programId, ?int $groupId, ProgramStatusRead $read, string $to, mixed $result): ?ProgramSaveOutcome
    {
        if (!$save->isReported() || $to === $read->getStatus()) {
            return null;
        }

        $events = $this->events;
        assert($events !== null);

        try {
            $events->broadcast(new ProgramStatusChanged($programId, $to, $read->getStatus(), $save->getActorId(), $read->everLive()));
        } catch (DatastoreErrorException $e) {
            if ($this->unitActive()) {
                throw $e;
            }

            // Every write stays. The caller logs and answers it as it answers a failed listener today.
            return ProgramSaveOutcome::reportFailed($programId, $groupId, $read, $result, $e);
        }

        return null;
    }

    /** The status the save moves to, the one the guard read when it names none. */
    protected function targetOf(ProgramSave $save, ProgramStatusRead $read): string
    {
        return $save->getToStatus() !== '' ? $save->getToStatus() : $read->getStatus();
    }

    protected function unitActive(): bool
    {
        return $this->unitOfWork !== null && $this->unitOfWork->isActive();
    }

    /**
     * The id of the row an insert wrote, read from a program or from any
     * record's identity, or null when it names none.
     */
    protected function insertedId(mixed $record): ?int
    {
        if ($record instanceof Program) {
            return $record->getId();
        }

        $identity = $record instanceof DataModel ? $record->getIdentity() : [];
        $id = $identity['id'] ?? null;

        return is_numeric($id) && (int) $id > 0 ? (int) $id : null;
    }

    /**
     * Undoes a create that failed or was refused after its insert, where no
     * unit of work will. A live program is marked as never live first, so
     * its deletion sends no `program.deleted`. A draft already holds the
     * mark, unless writing it is what failed.
     */
    protected function abandon(?int $programId, string $status): void
    {
        if ($programId === null || $this->unitActive() || $this->programs === null) {
            return;
        }

        if ($status !== ProgramStatusTransitions::DRAFT) {
            $this->statusWriter->markUnannounced($programId);
        }

        try {
            $this->programs->delete($programId);
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e, sprintf('Could not delete program %d after its create failed. It stays behind.', $programId), ['programId' => $programId]);
        }
    }

    /**
     * Logs a create that failed after its insert with something other than a
     * datastore error, naming the program, before it is undone. The router
     * logs any Throwable but a RestException as an error with its message,
     * so this line is a warning that adds the program the router can't know,
     * and names the class without repeating the message. A RestException is
     * an answer the route gives and the router does not log, so its message
     * goes here.
     */
    protected function logUndone(\Throwable $e, int $programId): void
    {
        $this->logger->logException(
            new \Exception($e instanceof RestException ? $e->getMessage() : get_class($e), (int) $e->getCode()),
            sprintf('A program create failed with %s after inserting program %d, so what it wrote is undone.', get_class($e), $programId),
            ['programId' => $programId, 'thrown' => ['class' => get_class($e), 'file' => $e->getFile(), 'line' => $e->getLine()]],
            LoggerLevel::Warning
        );
    }
}
