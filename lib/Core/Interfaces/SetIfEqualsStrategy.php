<?php

namespace Siren\Core\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;

/**
 * Sets a column on a row only while the column still holds the value the
 * caller read, in a single UPDATE, and says whether the row matched.
 *
 * Two requests can read the same status and both decide to move it. The
 * condition in the UPDATE lets only the one whose read is still true write.
 * The framework's query strategy updates by primary key alone and reports no
 * affected rows, so this needs a platform implementation, as
 * {@see SetIfNullStrategy} does. The implementations sit beside that one's
 * and are bound where it is bound: Siren Cloud, WordPress and the
 * integration test bootstrap.
 */
interface SetIfEqualsStrategy
{
    /**
     * @param string $tableName Fully-prefixed table name.
     * @param array<string, int|string> $where Column and value pairs that pick the row. All must match.
     * @param string $column The column to set.
     * @param string $expected The value the column must hold now.
     * @param string $value The value to set it to.
     * @return bool Whether a row matched `$where` and held `$expected`. True also when `$value`
     *              equals `$expected`, though MySQL then reports no changed row, so the
     *              implementation counts matched rows rather than changed ones.
     * @throws DatastoreErrorException
     */
    public function setIfEquals(string $tableName, array $where, string $column, string $expected, string $value): bool;
}
