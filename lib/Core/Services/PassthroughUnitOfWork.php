<?php

namespace Siren\Core\Services;

use Siren\Core\Interfaces\UnitOfWork;

/**
 * A unit of work that runs the work directly, with no transaction.
 *
 * Bound on platforms that do not give Siren a transaction it can own.
 * Nothing is undone on failure, which is how those platforms behaved before
 * units of work existed.
 */
class PassthroughUnitOfWork implements UnitOfWork
{
    /** @inheritDoc */
    public function run(callable $work, ?callable $shouldCommit = null)
    {
        return $work();
    }

    /** @inheritDoc */
    public function isActive(): bool
    {
        return false;
    }

    /** @inheritDoc */
    public function fail(\Throwable $reason): void
    {
    }

    /** @inheritDoc */
    public function afterCommit(callable $work): void
    {
        $work();
    }
}
