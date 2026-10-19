<?php

namespace Siren\Core\Support;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Core\Interfaces\CanIncrementAtomically;

/**
 * Passes increment() from a datastore to its handler, as the framework's
 * decorator traits pass the other datastore methods.
 *
 * @see CanIncrementAtomically
 */
trait WithAtomicIncrementDecorator
{
    /** @inheritDoc */
    public function increment(int $id, string $column, int $delta, bool $floorAtZero = false): void
    {
        if (!$this->datastoreHandler instanceof CanIncrementAtomically) {
            throw new DatastoreErrorException('This datastore cannot add to a column atomically.');
        }

        $this->datastoreHandler->increment($id, $column, $delta, $floorAtZero);
    }
}
