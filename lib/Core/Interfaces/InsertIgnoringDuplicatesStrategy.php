<?php

namespace Siren\Core\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;

/**
 * Inserts many rows, one statement per 500, and skips each row a unique key
 * already holds, leaving the existing row as it is. The counts of the
 * statements add up.
 *
 * Table and column names are code constants, never input. The table and
 * each column are quoted alike as identifiers, doubling a backtick inside a
 * name, as the MySQL parser's `?n` does. Values go in as parameters. Every
 * row names the same columns in the same order.
 */
interface InsertIgnoringDuplicatesStrategy
{
    /**
     * @param string $tableName Fully-prefixed table name.
     * @param list<array<string, int|string|null>> $rows Column => value for each row. An empty list sends nothing.
     * @return int How many rows this call wrote.
     * @throws \InvalidArgumentException When the rows do not all name the same columns. Nothing is sent.
     * @throws DatastoreErrorException
     */
    public function insertIgnoringDuplicates(string $tableName, array $rows): int;
}
