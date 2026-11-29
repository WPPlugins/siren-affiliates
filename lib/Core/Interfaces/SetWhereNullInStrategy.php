<?php

namespace Siren\Core\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;

/**
 * Sets columns on every row whose key is in a list and whose guard column is
 * still NULL, one UPDATE per 500 values, and says how many rows it changed.
 *
 * The NULL condition sits inside each statement, so a row two calls both
 * reach is changed once and keeps the values the first call gave it. The
 * count is how many rows this call changed. The framework's query strategy
 * updates by primary key alone and reports no affected rows, so this needs a
 * platform implementation, as {@see SetIfNullStrategy} does.
 *
 * Membership history ends open holds this way, so a hold two removals both
 * reach keeps the end the first one gave it.
 *
 * @see \Siren\SaaS\Strategies\MySqlSetWhereNullInStrategy
 * @see \Siren\WordPress\Integration\Services\WordPressSetWhereNullInStrategy
 */
interface SetWhereNullInStrategy
{
    /**
     * Table and column names are code constants, never input. The strategy
     * quotes the table and each column alike as identifiers, doubling a
     * backtick inside a name, as the MySQL parser's `?n` does, and does not
     * check them further. Values go
     * in as parameters.
     *
     * @param string $tableName Fully-prefixed table name.
     * @param array<string, int|string> $where Column and value pairs every changed row matches. Carry the tenant here. A null value is refused, because `= NULL` matches nothing on MySQL and `= ''` matches the empty string on WordPress.
     * @param string $inColumn The column whose value must be in the list.
     * @param list<int> $inValues The values. An empty list changes nothing and sends nothing.
     * @param string $nullColumn The column that must still be NULL for a row to change.
     * @param array<string, int|string|null> $set The columns to set and their values. Must set $nullColumn to a value that is not NULL.
     * @return int How many rows this call changed.
     * @throws \InvalidArgumentException When $set does not set $nullColumn to a value that is not NULL, or a $where value is null. Nothing is sent.
     * @throws DatastoreErrorException When a statement fails. The statements before it stand.
     */
    public function setWhereNullIn(string $tableName, array $where, string $inColumn, array $inValues, string $nullColumn, array $set): int;
}
