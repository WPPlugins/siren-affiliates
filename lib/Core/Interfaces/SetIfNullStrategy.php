<?php

namespace Siren\Core\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;

/**
 * Sets a column on a row only while the column is still NULL, in a single
 * UPDATE, and says whether it did.
 *
 * Two requests can read the same empty column and both try to fill it. The
 * condition in the UPDATE lets only the first one win. The framework's query
 * strategy updates by primary key alone and reports no affected rows, so this
 * needs a platform implementation, as {@see AtomicIncrementStrategy} does.
 *
 * @see \Siren\SaaS\Strategies\MySqlSetIfNullStrategy
 * @see \Siren\WordPress\Integration\Services\WordPressSetIfNullStrategy
 */
interface SetIfNullStrategy
{
    /**
     * @param string $tableName Fully-prefixed table name.
     * @param array<string, int|string> $where Column and value pairs that pick the row. All must match.
     * @param string $column The column to fill.
     * @param int|string $value The value to fill it with.
     * @return bool Whether this call filled it. False when it was already set or the row is gone.
     * @throws DatastoreErrorException
     */
    public function setIfNull(string $tableName, array $where, string $column, int|string $value): bool;
}
