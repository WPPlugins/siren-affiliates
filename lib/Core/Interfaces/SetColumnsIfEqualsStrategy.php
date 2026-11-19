<?php

namespace Siren\Core\Interfaces;

use InvalidArgumentException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;

/**
 * Sets several columns on a row in one UPDATE, only while one column still
 * holds the value the caller read, and says whether the row matched.
 *
 * {@see SetIfEqualsStrategy} sets the one column it checks. When other
 * columns must change with it, a second write leaves a moment where the
 * row holds the new value and not the others, and a process that dies
 * there leaves it that way. This sets them all in the one statement. It is
 * bound where SetIfEqualsStrategy is bound: Siren Cloud, WordPress and the
 * integration test bootstrap.
 */
interface SetColumnsIfEqualsStrategy
{
    /**
     * @param string $tableName Fully-prefixed table name.
     * @param array<string, int|string> $where Column and value pairs that pick the row. All must match.
     * @param string $column The column that must hold `$expected`.
     * @param string $expected The value the column must hold now.
     * @param array<string, int|string|null> $values The columns to set and their values. Null sets SQL NULL.
     *        It must set `$column` to a value other than `$expected`, because MySQL counts changed
     *        rows, so a matched row that changes nothing would read as no match.
     * @return bool Whether a row matched `$where` and held `$expected`, so every column was set.
     * @throws InvalidArgumentException When `$values` does not move `$column` off `$expected`.
     * @throws DatastoreErrorException
     */
    public function setColumnsIfEquals(string $tableName, array $where, string $column, string $expected, array $values): bool;
}
