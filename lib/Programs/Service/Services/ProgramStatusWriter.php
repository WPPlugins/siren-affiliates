<?php

namespace Siren\Programs\Service\Services;

use Siren\Core\Support\LoggableThrowable;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Core\Interfaces\UnitOfWork;
use Siren\Programs\Core\Events\ProgramWentLive;
use Siren\Programs\Core\Interfaces\ProgramStatusSwap;
use Siren\Programs\Core\Models\ProgramStatusRead;
use Siren\Programs\Core\Services\ProgramStatusTransitions;

/**
 * Writes a program's status and its `notYetLive` mark together. These paths
 * use it, after ProgramStatusGuard allowed the save. Five callers reach it
 * through ProgramSaveService, which writes in the order its class comment
 * gives. The three writers from before drafts that ProgramStatusGuard names
 * use neither.
 *
 * - CreateNewProgram, through the service, calls created() inside the
 *   create's unit of work: right after the insert for a draft, so the mark is
 *   there before anything else is written, and for a live program last, once
 *   the ProgramActionEvent listeners have written its settings, so the
 *   announcement waits for the whole create on WordPress too. When a step in
 *   between fails on WordPress the service calls markUnannounced() for a live
 *   program before it deletes it.
 * - UpdateProgram, through the service, calls write() with the guard's read,
 *   inside its lock and its unit of work: before the other fields on Siren
 *   Cloud and after them on WordPress. When write() returns false the route
 *   answers 409 with context `['type' => 'PROGRAM_STATUS_CHANGED']`, its unit
 *   undoes everything and the editor reloads the program.
 * - DeleteProgram, through the service, calls write() with `deleted` when its
 *   first DELETE moves a program to the trash, inside its lock.
 * - ProgramBulkAction passes a `$writeStatus` callback to
 *   StatusBulkActionService::apply() that hands each program to the service,
 *   which holds it, asks the guard and calls write() with the read.
 * - CreateRecipePrograms calls created() inside its unit of work for each
 *   program, with the status it creates the program with, `draft` included.
 * - RecipeDraftGoLive, through the service, calls write() with the guard's
 *   read for each recipe draft it takes live, holding the program and its
 *   bound group. When the guard refuses, the service calls forgetCachedRow()
 *   and reads the status again.
 *
 * Both writes run in one UnitOfWork, nested in the caller's when there is
 * one, and on Siren Cloud a failure undoes both. On WordPress the unit of
 * work is a passthrough and UnitOfWork::isActive() is false. There write()
 * undoes its own status write when the mark write after it fails, by swapping
 * the status back to the one read, so the status and the mark never disagree.
 * created() makes one write, the mark, and the caller deletes the program it
 * inserted when created() throws there.
 *
 * ProgramWentLive is broadcast once the unit and every unit around it are
 * saved, through UnitOfWork::afterCommit(). The announcement is at most once:
 * there is no outbox and no retry, so a listener that fails, or a process
 * that dies between the commit and the broadcast, loses that program's
 * `program.created` for good. A failing listener is logged with its
 * exception and the program id. The fact comes from the swap, not
 * from the mark: a write goes live for the first time when the swap moved the
 * program from a status read as never live (`draft`, or `deleted` with the
 * mark) to `active` or `inactive`. A program that went live never returns to
 * `draft`, so only one swap out of `draft` can win, and a go-live followed at
 * once by a pause announces the program once. The `deleted` case relies on
 * the caller's ProgramSaveLock, under which the mark can't change between the
 * guard's read and this write.
 */
class ProgramStatusWriter
{
    public function __construct(
        protected ProgramStatusSwap $swap,
        protected ProgramGoLiveRecord $goLive,
        protected UnitOfWork $unitOfWork,
        protected EventStrategy $events,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * Records the status of a program just created, inside the unit of work
     * that created it.
     *
     * - `draft`: marks it `notYetLive`.
     * - `active` or `inactive`: broadcasts ProgramWentLive once the unit is saved.
     *
     * @throws DatastoreErrorException When the mark can't be written, after logging a message that names `program <id> `. On Siren Cloud the caller's unit is undone. On WordPress the caller deletes the program.
     */
    public function created(int $programId, string $status, ?int $actorId = null): void
    {
        if ($status === ProgramStatusTransitions::DRAFT) {
            try {
                $this->goLive->markNotYetLive($programId);
            } catch (DatastoreErrorException $e) {
                $this->logger->logException($e, sprintf('Could not mark program %d as not yet live after creating it as a draft.', $programId), ['programId' => $programId]);

                throw $e;
            }

            return;
        }

        if ($this->goesLive($status)) {
            $this->announceAfterCommit($programId, $status, $actorId);
        }
    }

    /**
     * Drops the program's cached row through ProgramStatusSwap, so the next
     * read of it in this request reads the database. ProgramSaveService calls
     * it before it reads a status again inside the locks.
     */
    public function forgetCachedRow(int $programId): void
    {
        $this->swap->forgetCachedRow($programId);
    }

    /**
     * Whether the database still holds the program at `$status`, read past
     * this request's cache through ProgramStatusSwap's same-status swap, which
     * writes nothing. DeleteProgram asks it under the program lock before a
     * purge, so the purge acts only on a program still in the trash.
     *
     * @throws DatastoreErrorException When the status can't be read.
     */
    public function stillHolds(int $programId, string $status): bool
    {
        return $this->swap->swapStatus($programId, $status, $status);
    }

    /**
     * Moves a stored program from the status the guard read to `$toStatus`.
     *
     * - Writes `status` only while the stored status is still the one read,
     *   through ProgramStatusSwap. That holds when the two are equal too, so a
     *   save that changes only settings can't land on a program whose status
     *   moved after the guard read it. When the status moved, it writes
     *   nothing else and returns false.
     * - `$toStatus` `active` or `inactive` on a program read as never live:
     *   removes the mark in the same unit, and broadcasts ProgramWentLive once
     *   the unit is saved.
     * - Any other move leaves the mark as it is and broadcasts nothing.
     * - When removing the mark fails and no unit of work is active, swaps the
     *   status back to the one read before throwing. A failed swap back is
     *   logged with the program id and both statuses, and the mark's error is
     *   the one thrown.
     *
     * @return bool Whether the status was written. False when the stored status differs from the one read.
     * @throws DatastoreErrorException When a write fails, after logging a message that names `program <id> ` and both statuses. Nothing of the write stays.
     */
    public function write(int $programId, ProgramStatusRead $read, string $toStatus, ?int $actorId = null): bool
    {
        $from = $read->getStatus();

        return (bool) $this->unitOfWork->run(function () use ($programId, $read, $from, $toStatus, $actorId): bool {
            try {
                $swapped = $this->swap->swapStatus($programId, $from, $toStatus);
            } catch (DatastoreErrorException $e) {
                $this->logger->logException($e, sprintf('Could not move program %d from %s to %s.', $programId, $from, $toStatus), ['programId' => $programId]);

                throw $e;
            }

            if (!$swapped) {
                return false;
            }

            if ($read->everLive() || !$this->goesLive($toStatus)) {
                return true;
            }

            try {
                $this->goLive->clearNotYetLive($programId);
            } catch (DatastoreErrorException $e) {
                $this->logger->logException($e, sprintf('Could not clear the not yet live mark of program %d while moving it from %s to %s.', $programId, $from, $toStatus), ['programId' => $programId]);

                if (!$this->unitOfWork->isActive()) {
                    $this->putBack($programId, $from, $toStatus);
                }

                throw $e;
            }

            $this->announceAfterCommit($programId, $toStatus, $actorId);

            return true;
        });
    }

    /**
     * Marks a program whose create failed before it was announced as never
     * live, so that deleting it sends no `program.deleted`
     * (ProgramDatastore::delete() reads the mark for ProgramDeleted::wentLive()).
     * CreateNewProgram calls it on WordPress, where no transaction undoes the
     * insert, for a program it created live and is about to delete. A draft
     * already holds the mark. A failure is logged with the program id and not
     * thrown, since the create's own error is the one to answer.
     *
     * @return bool Whether the mark was written.
     */
    public function markUnannounced(int $programId): bool
    {
        try {
            $this->goLive->markNotYetLive($programId);
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e, sprintf('Could not mark program %d as never live before deleting it after its create failed. Its deletion may be announced.', $programId), ['programId' => $programId]);

            return false;
        }

        return true;
    }

    /**
     * Whether a status is one a program runs in.
     */
    protected function goesLive(string $status): bool
    {
        return $status === ProgramStatusTransitions::ACTIVE || $status === ProgramStatusTransitions::INACTIVE;
    }

    /**
     * Swaps the status back to the one read, where no transaction undoes the write. A failure is logged, and the caller's own error is the one thrown.
     */
    protected function putBack(int $programId, string $from, string $to): void
    {
        try {
            $this->swap->swapStatus($programId, $to, $from);
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e, sprintf('Could not put program %d back from %s to %s. Its status and its not yet live mark now disagree.', $programId, $to, $from), ['programId' => $programId]);
        }
    }

    /**
     * Broadcasts ProgramWentLive once the unit and every unit around it are
     * saved. At most once: nothing records whether the broadcast happened, and
     * nothing retries it. A listener that throws is logged with its exception
     * and the program id, and the rest of that broadcast is lost.
     */
    protected function announceAfterCommit(int $programId, string $status, ?int $actorId): void
    {
        $this->unitOfWork->afterCommit(function () use ($programId, $status, $actorId): void {
            try {
                $this->events->broadcast(new ProgramWentLive($programId, $status, $actorId));
            } catch (\Throwable $e) {
                // The program is saved and live, so a listener's failure can't undo it, and the announcement is not sent again.
                $this->logger->logException(
                    LoggableThrowable::exception($e),
                    sprintf('A listener failed on the go-live of program %d, and its announcement is not retried.', $programId),
                    LoggableThrowable::context($e, ['programId' => $programId])
                );
            }
        });
    }
}
