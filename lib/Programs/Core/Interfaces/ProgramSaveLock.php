<?php

namespace Siren\Programs\Core\Interfaces;

use Siren\Programs\Core\Exceptions\ProgramSaveBusyException;

/**
 * Runs one save of an existing program alone, from the readiness read to the
 * end of its writes.
 *
 * ProgramStatusGuard decides from what it reads: the stored status, the
 * `notYetLive` mark and the stored settings. ProgramStatusSwap makes the
 * status write conditional on the status, but nothing makes the settings
 * writes conditional on the settings the guard read. Two saves of one program
 * at once could each pass the guard against the other's old state, so a draft
 * edited unready could still go live, or a stale read could edit a trashed
 * program that went live in between. Holding the program for the whole save
 * keeps a second save from reading until the first is saved.
 *
 * Every save of an existing program that can change its status or settings
 * holds it, through ProgramSaveService, which takes it for each caller:
 * UpdateProgram, DeleteProgram, ProgramBulkAction for each program it moves,
 * and RecipeDraftGoLive for each recipe draft it takes live. UpdateProgram
 * and DeleteProgram also take it themselves around the service, so the
 * service's take is re-entrant inside theirs (see LockedProgramSaves), and
 * DeleteProgram's read that picks the trash or the purge stays inside one
 * take. A create needs no lock, since no other save can name the
 * program until the create answers with its id.
 *
 * The lock is a row in the shared lock table, so the caller takes it outside
 * any unit of work and runs the unit inside the work. On Siren Cloud the
 * unit's transaction then ends before the lock is released, and a lock row
 * written inside a transaction would be invisible to the request it must stop.
 *
 * @see \Siren\Transactions\Core\Interfaces\TransactionRefundLock, the same pattern for refunds.
 */
interface ProgramSaveLock
{
    /**
     * Runs the work while holding the program. A caller that already holds it
     * in this request runs at once.
     *
     * @template T
     * @param callable(): T $work
     * @return T
     * @throws ProgramSaveBusyException When another request holds the program for longer than this one waits.
     * @throws \Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException When the lock row can't be read or written. Nothing of the work runs. The implementation logs it with the program id before it throws, as LockedProgramSaves does, since ProgramSaveService answers it as PROGRAM_LOCK_UNREADABLE without logging it again. Each route answers 500 with context `['type' => 'PROGRAM_LOCK_UNREADABLE']`.
     */
    public function run(int $programId, callable $work): mixed;

    /**
     * Runs the work while holding every one of the programs, for a write that
     * must see them all at once, such as ProgramBulkAction's
     * `permanent_delete`.
     *
     * It takes them in ascending id order. The first waits as run() does.
     * Every later one is tried once, without waiting, so a batch of up to
     * BulkIdsMiddleware::MAX_IDS programs takes its locks in the time of one
     * wait and a run of inserts, and the first lock can't expire before the
     * work starts. A program held by another request, at any place in the
     * order, releases every lock taken so far and throws at once, so nothing
     * of the work runs. Programs this request already holds count as taken.
     *
     * @template T
     * @param list<int> $programIds
     * @param callable(): T $work
     * @return T
     * @throws ProgramSaveBusyException When another request holds any of them. getProgramId() names the first held one in id order.
     * @throws \Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException When a lock row can't be read or written, after releasing what was taken and logging with the program id. Nothing of the work ran.
     */
    public function runAll(array $programIds, callable $work): mixed;
}
