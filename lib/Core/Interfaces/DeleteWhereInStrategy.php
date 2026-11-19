<?php

namespace Siren\Core\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;

/**
 * Deletes every row that matches some columns and has one column in a list,
 * in one DELETE.
 *
 * The framework's query strategy deletes one row at a time, by exact values.
 * Removing 140 collaborators from a program that way sent 140 deletes, and
 * each round trip to the database added to the wait. This needs a platform
 * implementation, as {@see SetIfNullStrategy} does.
 *
 * @see \Siren\SaaS\Strategies\MySqlDeleteWhereInStrategy
 * @see \Siren\WordPress\Integration\Services\WordPressDeleteWhereInStrategy
 */
interface DeleteWhereInStrategy
{
    /**
     * @param string $tableName Fully-prefixed table name.
     * @param array<string, int|string> $where Column and value pairs every deleted row matches. Carry the tenant here.
     * @param string $column The column whose value must be in the list.
     * @param list<int> $values The values to delete. An empty list deletes nothing.
     * @return int How many rows were deleted.
     * @throws DatastoreErrorException
     */
    public function deleteWhereIn(string $tableName, array $where, string $column, array $values): int;
}
