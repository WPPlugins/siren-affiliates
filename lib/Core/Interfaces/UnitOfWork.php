<?php

namespace Siren\Core\Interfaces;

use Siren\Core\Exceptions\UnitOfWorkFailedException;

/**
 * Runs a group of writes so that either all of them are saved or none are.
 *
 * A sale writes a transaction, its line items, a mapping, conversions and
 * obligations. Creating a collaborator writes the record, its tracking code
 * and its program bindings. When one of those writes fails part way, the rows
 * already written must not stay behind: a transaction with no mapping cannot
 * be found by a replay, and a tracking code with no collaborator credits
 * nobody.
 *
 * Each platform binds its own implementation. The hosted platform runs the
 * work in a database transaction (see
 * {@see \Siren\SaaS\Database\DatabaseUnitOfWork}). WordPress binds
 * {@see \Siren\Core\Services\PassthroughUnitOfWork}, which runs the work as
 * it always ran.
 *
 * The rules a transactional implementation follows:
 *
 * - The work is saved only when it returns without throwing, no write inside
 *   it failed, and the optional commit check accepts the result.
 * - A write that fails inside the work fails the whole unit, even when the
 *   code that made the write caught the error and carried on. Much of Siren
 *   logs a datastore error and continues, which is how half a sale used to
 *   be saved.
 * - Units nest. An inner unit that fails undoes only its own writes and
 *   throws, and the outer unit carries on if the caller handles that.
 * - Work that must not be able to undo the unit waits for it, through
 *   {@see self::afterCommit()}. A caught write failure still fails the unit,
 *   and a deadlock ends its transaction, so nothing inside the unit can keep
 *   a side write from costing the writes that matter.
 */
interface UnitOfWork
{
    /**
     * @template T
     * @param callable(): T $work
     * @param (callable(T): bool)|null $shouldCommit Receives the result of the work. Return false
     *        to undo the writes and still get the result back, for example when the work produced
     *        an error response instead of throwing.
     * @return T
     * @throws UnitOfWorkFailedException When a write inside the work failed. Nothing was saved.
     * @throws \Throwable Whatever the work throws, after its writes are undone.
     */
    public function run(callable $work, ?callable $shouldCommit = null);

    /**
     * Whether a unit of work is running right now.
     */
    public function isActive(): bool;

    /**
     * Marks the running unit as failed, so it is undone when it ends.
     * Does nothing when no unit is running.
     */
    public function fail(\Throwable $reason): void;

    /**
     * Runs the work once the running unit and every unit around it are saved,
     * outside any transaction. It never runs if one of them is undone. It runs
     * at once when no unit is running.
     *
     * A failure here can't undo what was saved, so it must not reach the
     * caller of the unit either. The work handles its own failures.
     *
     * @see RunsWorkOnRollBack The undo half, for work that must run when the unit is undone.
     *
     * @param callable(): void $work
     */
    public function afterCommit(callable $work): void;
}
