<?php

namespace Siren\Reporting\Database\Service\UpgradeRoutines;

use Siren\Vendor\PHPNomad\Database\Interfaces\TableExistsStrategy;
use Siren\Vendor\PHPNomad\Database\Interfaces\TableUpdateStrategy;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Logger\Enums\LoggerLevel;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Update\Interfaces\UpgradeRoutine;
use Siren\Reporting\Database\Service\Datastores\ConnectionHealth\ConnectionHealthTable;

/**
 * Brings an installed connection health table up to the columns its
 * definition holds, such as Broken Since, which version 2 of the table added.
 *
 * WordPress creates the table with CREATE TABLE IF NOT EXISTS and never reads
 * the table's version, so a site that installed version 1 has no other way to
 * get a column added later.
 *
 * Safe to run more than once: a column that is there already is left alone.
 * A table that isn't there yet is skipped, since CREATE TABLE builds it with
 * every column of the definition. Any failure on a table that is there is
 * logged at error with the table name and rethrown, so a refused ALTER is not
 * recorded as a finished upgrade that is never retried.
 * WordPress runs it through its versioned upgrades, and the SaaS runs it with
 * its other upgrade routines on every boot.
 */
class SyncConnectionHealthColumns implements UpgradeRoutine
{
    public function __construct(
        // The column sync works on the table definition itself.
        /** @phpstan-ignore phpnomad.database.concreteTableHint */
        protected ConnectionHealthTable $table,
        protected TableUpdateStrategy $strategy,
        protected TableExistsStrategy $tables,
        protected LoggerStrategy $logger
    ) {
    }

    public static function getTargetVersion(): string
    {
        return '3.6.270';
    }

    /**
     * @throws DatastoreErrorException
     */
    public function up(): void
    {
        if (!$this->tables->exists($this->table->getName())) {
            return;
        }

        try {
            $this->strategy->syncColumns($this->table);
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e, 'The connection health table could not take its new columns.', [
                'table' => $this->table->getName(),
            ], LoggerLevel::Error);

            throw $e;
        }
    }
}
