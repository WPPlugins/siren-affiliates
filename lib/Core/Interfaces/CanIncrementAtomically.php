<?php

namespace Siren\Core\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;

/**
 * A datastore that can add to a numeric column in one statement.
 *
 * Counters and running totals were updated by reading the row, adding in PHP
 * and writing the sum back. Two requests doing that at the same moment both
 * read the same number, and one of the two additions is lost. This adds in
 * the database (`SET column = column + ?`), so every addition lands.
 *
 * @see AtomicIncrementStrategy
 */
interface CanIncrementAtomically
{
    /**
     * @param int $id The row's id.
     * @param string $column The numeric column to add to.
     * @param int $delta The amount to add. Negative subtracts.
     * @param bool $floorAtZero Stop at zero when the result would be negative.
     * @throws DatastoreErrorException
     */
    public function increment(int $id, string $column, int $delta, bool $floorAtZero = false): void;
}
