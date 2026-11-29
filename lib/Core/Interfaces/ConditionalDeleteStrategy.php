<?php

namespace Siren\Core\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;

/**
 * Deletes the rows that match a set of conditions in a single DELETE, and
 * says how many went.
 *
 * A datastore's deleteWhere() reads the matching rows and then deletes each
 * by its key. A row that another request changed between the two goes
 * anyway, so a condition that guards the delete, such as "only while a link
 * wrote this row", does not hold under concurrency. Here the conditions are
 * part of the DELETE, so the database checks them against the row as it is
 * when the delete takes its lock. The framework's query strategy deletes by
 * key alone and reports no affected rows, so this needs a platform
 * implementation, as {@see SetIfNullStrategy} does.
 *
 * Siren Cloud and WordPress implement it.
 *
 * @see \Siren\SaaS\Strategies\MySqlConditionalDeleteStrategy
 * @see \Siren\WordPress\Integration\Services\WordPressConditionalDeleteStrategy
 */
interface ConditionalDeleteStrategy
{
    /**
     * @param string $tableName Fully-prefixed table name.
     * @param array<string, int|string> $where Column and value pairs. All must match.
     * @param string $inColumn A column that must hold one of $inValues.
     * @param list<int|string> $inValues The values it may hold. None means no row matches.
     * @return int How many rows this call deleted.
     * @throws DatastoreErrorException
     */
    public function deleteWhere(string $tableName, array $where, string $inColumn, array $inValues): int;
}
