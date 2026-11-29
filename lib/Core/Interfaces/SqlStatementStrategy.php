<?php

namespace Siren\Core\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;

/**
 * Runs one SQL statement the datastores can't express, on whichever
 * database the platform keeps. The activity backfill reads history across
 * four tables and writes the rollup from it in `INSERT ... SELECT` and
 * `UPDATE ... JOIN` statements, so it needs more than a datastore's
 * query builder.
 *
 * The caller builds a finished statement. It never carries a value from a
 * request: every number is an id the caller read or an org's own, and every
 * name comes from a table definition in code.
 *
 * @see \Siren\SaaS\Strategies\MySqlSqlStatementStrategy
 * @see \Siren\WordPress\Integration\Services\WordPressSqlStatementStrategy
 */
interface SqlStatementStrategy
{
    /**
     * @return list<array<string, mixed>> The rows a SELECT answers.
     * @throws DatastoreErrorException
     */
    public function select(string $sql): array;

    /**
     * @return int The rows the statement changed.
     * @throws DatastoreErrorException
     */
    public function execute(string $sql): int;
}
