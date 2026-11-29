<?php

namespace Siren\Core\Interfaces;

/**
 * A {@see UnitOfWork} that can tell its caller when the unit is undone, the
 * mirror of {@see UnitOfWork::afterCommit()}.
 *
 * A caller that remembers something while a unit runs, such as an org it
 * just seeded, can forget it again when the unit takes the seeding's rows
 * with it. Platforms that never undo a write, such as WordPress, bind a unit
 * that doesn't implement this, and a caller then treats the unit as one that
 * is never undone.
 */
interface RunsWorkOnRollBack extends UnitOfWork
{
    /**
     * Runs the work when the running unit, or any unit around it, is undone.
     * It never runs when every one of them is saved, and it is dropped then.
     * It does nothing when no unit is running, since nothing can be undone.
     *
     * The work runs after the writes are undone. Usually that is outside the
     * transaction, as its level unwinds. After a deadlock the database has
     * already undone every level, so the work runs at once, inside the write
     * that failed, while the levels are still open, and work registered after
     * that runs as its level unwinds. Either way it runs once. A failure in it
     * goes no further than the unit's own error log, so the work handles its
     * own.
     *
     * @param callable(): void $work
     */
    public function afterRollBack(callable $work): void;
}
