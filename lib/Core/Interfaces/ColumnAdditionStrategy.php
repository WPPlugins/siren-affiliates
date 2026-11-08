<?php

namespace Siren\Core\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;

/**
 * Adds one named column to a table that already exists, and touches nothing
 * else.
 *
 * The framework's column sync compares a whole table with its definition. On
 * WordPress it also reads the column list of every database the database user
 * can see, and drops what the definition doesn't declare. A column that a
 * table can live without goes through here instead, so adding it can't remove
 * or change anything a merchant has.
 *
 * Both methods read and change the current database only.
 *
 * @see \Siren\WordPress\Integration\Services\WordPressColumnAdditionStrategy
 * @see \Siren\SaaS\Strategies\MySqlColumnAdditionStrategy
 */
interface ColumnAdditionStrategy
{
    /**
     * @param string $tableName Fully-prefixed table name.
     * @param string $columnName
     * @return bool False only when the table was read and has no such column.
     * @throws \Throwable When the table can't be read, so nobody remembers that as an answer.
     */
    public function hasColumn(string $tableName, string $columnName): bool;

    /**
     * @param string $tableName Fully-prefixed table name.
     * @param string $columnName
     * @param string $definition The column's type and attributes, such as `VARCHAR(64) NULL DEFAULT NULL`.
     * @return void
     * @throws DatastoreErrorException When the database refuses the change.
     */
    public function addColumn(string $tableName, string $columnName, string $definition): void;
}
