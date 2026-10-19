<?php

namespace Siren\Core\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;

/**
 * Adds to a numeric column in a single UPDATE statement.
 *
 * The framework's query strategy writes values, not expressions, so
 * `SET column = column + ?` needs a platform implementation, the same way
 * adding a unique index does.
 *
 * @see \Siren\SaaS\Strategies\MySqlAtomicIncrementStrategy
 * @see \Siren\WordPress\Integration\Services\WordPressAtomicIncrementStrategy
 * @see UniqueIndexSyncStrategy
 */
interface AtomicIncrementStrategy
{
    /**
     * @param string $tableName Fully-prefixed table name.
     * @param string $column The numeric column to add to.
     * @param int $delta The amount to add. Negative subtracts.
     * @param array<string, int|string> $where Column and value pairs that pick the row. All must match.
     * @param bool $floorAtZero Stop at zero when the result would be negative.
     * @throws DatastoreErrorException
     */
    public function increment(string $tableName, string $column, int $delta, array $where, bool $floorAtZero = false): void;
}
