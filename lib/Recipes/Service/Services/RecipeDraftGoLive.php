<?php

namespace Siren\Recipes\Service\Services;

use Siren\Programs\Core\Services\MoneyFlips;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Programs\Core\Datastores\Program\Interfaces\ProgramDatastore;
use Siren\Programs\Core\Exceptions\CollaboratorGroupBusyException;
use Siren\Programs\Core\Exceptions\ProgramSaveBusyException;
use Siren\Programs\Core\Interfaces\CollaboratorGroupSaveLock;
use Siren\Programs\Core\Interfaces\ProgramSaveLock;
use Siren\Programs\Core\Models\Program;
use Siren\Programs\Core\Models\ProgramSave;
use Siren\Programs\Core\Models\ProgramSaveOutcome;
use Siren\Programs\Core\Services\ProgramStatusTransitions;
use Siren\Programs\Service\Services\ProgramBoundGroup;
use Siren\Programs\Service\Services\ProgramSaveService;
use Siren\Programs\Service\Services\ProgramStatusGuard;
use Siren\Programs\Service\Services\ProgramStatusWriter;
use Siren\Core\Support\LoggableThrowable;
use Siren\Recipes\Core\Events\RecipeApplyRequested;

/**
 * Takes a recipe program that CreateRecipePrograms drafted live, once the
 * import has written what it was waiting for.
 *
 * CreateRecipePrograms asks ProgramStatusGuard about each program before it
 * exists, so the guard sees only the recipe's values. Two things a program
 * needs come later in the same import. A cascade needs a collaborator group
 * that can walk it, and CreateRecipeCollaboratorGroups creates and binds that
 * group after every program. The units the recipe names are stored as
 * written, and the readiness check takes them as they are (CoreProgramReadinessCheck
 * keeps the list of non-currency units it accepts). So a program
 * the recipe asks to be live can arrive as a draft that is ready a moment
 * later.
 *
 * takeLive() hands the stored draft to ProgramSaveService, which asks the
 * guard again about it, as an activate of any draft is asked, holding the
 * program through ProgramSaveLock and, when the program is bound to a
 * collaborator group, that group through CollaboratorGroupSaveLock inside it,
 * as a bulk activate does. A structure switch of the group then can't land
 * between the readiness read and the write and leave a live cascade on a
 * flat group. The save goes through only from `draft`. When it is ready,
 * ProgramStatusWriter moves it to the status the recipe named, clears its
 * `notYetLive` mark and announces it with ProgramWentLive, so
 * `program.created` goes out once. The service raises no
 * ProgramStatusChanged for it. When it is still not ready, the service
 * reads its status again, uncached, and when it is still a draft it stays
 * one and its result names what it still lacks. A program the recipe itself
 * sets to `draft`, and one that is not a draft any more when this looks, are
 * left alone. When that program already holds the status the recipe names,
 * as when a job redelivers a finalize pass that took it live before the job
 * saved its results, its `drafted` result is cleared, so the answer the
 * replay gives is the first pass's. A move the rules refuse is logged here
 * with both statuses. A program another save moved after this one found it a draft
 * records a `failed` result with REASON_CHANGED. A program that stays a
 * draft because it is held, is gone or could not be read records a
 * `drafted` result with a reason, so the import's answer names it. A held
 * program or group is logged here, and a lock, binding or guard that could
 * not read logged itself.
 *
 * TakeRecipeDraftsLive calls it for every recipe program once the import is
 * done, and CreateRecipeCollaboratorGroups for each program it binds, because
 * in a single broadcast the group listeners run after every core listener.
 */
class RecipeDraftGoLive
{
    public function __construct(
        protected ProgramDatastore $programs,
        protected ProgramSaveLock $lock,
        protected ProgramStatusGuard $guard,
        protected ProgramStatusWriter $statusWriter,
        protected LoggerStrategy $logger,
        protected CollaboratorGroupSaveLock $groupLock,
        protected ProgramBoundGroup $boundGroup,
        protected ?MoneyFlips $flips = null
    ) {
    }

    /** The reason recorded for a program that another save was holding. */
    public const REASON_BUSY = 'Siren was saving this program elsewhere, so it stays a draft.';

    /** The reason recorded for a program that is gone. */
    public const REASON_MISSING = 'Siren could not find this program to take it live.';

    /** The reason recorded for a program Siren could not take live. */
    public const REASON_ERROR = 'Siren could not take this program live, so it stays a draft.';

    /**
     * The reason recorded, with outcome `failed`, for a program whose status
     * another save changed after this one found it a draft: while this one
     * waited for the program's lock, so the guard read another status, or
     * between the guard's read and the write. The import left it as that
     * save set it.
     */
    public const REASON_CHANGED = 'Another save changed this program while Siren was taking it live, so Siren left it as that save set it.';

    /**
     * Takes every program of the recipe that waits as a draft live, where it is ready.
     */
    public function takeAllLive(RecipeApplyRequested $event): void
    {
        foreach (array_keys($event->getPayload()->getPrograms()) as $key) {
            $this->takeLive($event, (string) $key);
        }
    }

    /**
     * Takes one recipe program live at the status the recipe names, when it
     * was drafted and is now ready. Never throws: a failure is logged with
     * the program id and the program stays a draft.
     *
     * @see ProgramSaveService
     */
    public function takeLive(RecipeApplyRequested $event, string $key): void
    {
        $status = $this->requestedStatus($event, $key);
        $programId = $event->getProgramIdForKey($key);

        if ($programId === null || !in_array($status, [ProgramStatusTransitions::ACTIVE, ProgramStatusTransitions::INACTIVE], true)) {
            return;
        }

        try {
            $stored = $this->storedStatus($programId);

            if ($stored !== ProgramStatusTransitions::DRAFT) {
                // A redelivered finalize pass finds the program it already took live. Its result says so, as the first pass's did.
                if ($stored === $status) {
                    $event->clearProgramResult($key);
                }

                return;
            }

            $outcome = $this->saves()->save(
                ProgramSave::of($programId, $status, ['status' => $status])
                    ->onlyFrom(ProgramStatusTransitions::DRAFT)
                    ->unreported()
                    ->byActor($event->getActorId())
            );
        } catch (RecordNotFoundException) {
            // Expected: the program was deleted after the import created it, so there is nothing left to take live.
            $event->recordProgramResult($key, 'drafted', self::REASON_MISSING);

            return;
        } catch (\Throwable $e) {
            $this->logger->logException(LoggableThrowable::exception($e), sprintf('Could not take recipe program %d live, so it stays a draft.', $programId), ['programId' => $programId]);
            $event->recordProgramResult($key, 'drafted', self::REASON_ERROR);

            return;
        }

        $this->record($event, $key, $programId, $outcome);
    }

    /**
     * The service for the go-live, built from what this class holds. It
     * holds the program and its bound group, asks the guard, and reads the
     * status again when the guard refuses a draft another save may have
     * moved. It raises no ProgramStatusChanged: ProgramWentLive announces the
     * program.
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
            null,
            $this->programs,
            $this->flips
        );
    }

    /**
     * Records what the go-live came to, as the editor redesign note's outcome
     * table gives it for a recipe draft.
     */
    protected function record(RecipeApplyRequested $event, string $key, int $programId, ProgramSaveOutcome $outcome): void
    {
        switch ($outcome->getKind()) {
            case ProgramSaveOutcome::SAVED:
                $event->clearProgramResult($key);
                $this->refreshCreatedProgram($event, $key, $programId);

                return;
            case ProgramSaveOutcome::PROGRAM_BUSY:
                $this->logger->logException(new ProgramSaveBusyException(sprintf('Another save holds program %d.', $programId), $programId), sprintf('Could not take recipe program %d live, so it stays a draft.', $programId), ['programId' => $programId]);
                $event->recordProgramResult($key, 'drafted', self::REASON_BUSY);

                return;
            case ProgramSaveOutcome::GROUP_BUSY:
                $groupId = (int) $outcome->getGroupId();
                $this->logger->logException(new CollaboratorGroupBusyException(sprintf('Another save holds collaborator group %d.', $groupId), $groupId), sprintf('Could not take recipe program %d live, so it stays a draft.', $programId), ['programId' => $programId]);
                $event->recordProgramResult($key, 'drafted', self::REASON_BUSY);

                return;
            case ProgramSaveOutcome::PROGRAM_NOT_READY:
                $event->recordProgramResult($key, 'drafted', null, $outcome->getMissing());

                return;
            case ProgramSaveOutcome::MISSING:
                $event->recordProgramResult($key, 'drafted', self::REASON_MISSING);

                return;
            case ProgramSaveOutcome::PROGRAM_STATUS_CHANGED:
            case ProgramSaveOutcome::LEFT_ALONE:
                // Another save moved the program after this one found it a draft. The import leaves it as that save set it.
                $event->recordProgramResult($key, 'failed', self::REASON_CHANGED);

                return;
            case ProgramSaveOutcome::STATUS_NOT_ALLOWED:
                // The rules refused the move, and nothing below logged it.
                $this->logger->error(
                    sprintf('Could not take recipe program %d live, since the status rules do not allow a move from %s to %s, so it stays a draft.', $programId, (string) $outcome->getFrom(), (string) $outcome->getTo()),
                    ['programId' => $programId, 'from' => $outcome->getFrom(), 'to' => $outcome->getTo()]
                );
                $event->recordProgramResult($key, 'drafted', self::REASON_ERROR);

                return;
            default:
                // A lock, binding or guard that could not read, each of which logged it.
                $event->recordProgramResult($key, 'drafted', self::REASON_ERROR);
        }
    }

    /**
     * The status the recipe names for the program, `active` when it names none, as CreateRecipePrograms reads it.
     */
    protected function requestedStatus(RecipeApplyRequested $event, string $key): string
    {
        $programData = $event->getPayload()->getPrograms()[$key] ?? null;

        return is_array($programData) ? (string) ($programData['status'] ?? ProgramStatusTransitions::ACTIVE) : '';
    }

    /**
     * The program's stored status, or null when the datastore returns something that is not a program.
     *
     * @throws RecordNotFoundException
     * @throws \Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException
     */
    protected function storedStatus(int $programId): ?string
    {
        $program = $this->programs->find($programId);

        return $program instanceof Program ? $program->getStatus() : null;
    }

    /**
     * Puts the live program in place of the draft among the programs this
     * broadcast created, so its answer shows the status it now has. A later
     * stanza of a job knows the program by id only and has none to replace.
     */
    protected function refreshCreatedProgram(RecipeApplyRequested $event, string $key, int $programId): void
    {
        if (!isset($event->getCreatedPrograms()[$key])) {
            return;
        }

        try {
            $program = $this->programs->find($programId);
        } catch (\Throwable $e) {
            $this->logger->logException(LoggableThrowable::exception($e), sprintf('Recipe program %d went live, but could not be read back.', $programId), ['programId' => $programId]);

            return;
        }

        if ($program instanceof Program) {
            $event->addCreatedProgram($key, $program);
        }
    }
}
