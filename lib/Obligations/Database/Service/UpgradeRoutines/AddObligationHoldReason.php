<?php

namespace Siren\Obligations\Database\Service\UpgradeRoutines;

use Siren\Vendor\PHPNomad\Database\Interfaces\TableUpdateStrategy;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Update\Interfaces\UpgradeRoutine;
use Siren\Obligations\Database\Service\Datastores\Obligation\ObligationsTable;

/**
 * Adds the `holdReason` column to an `obligations` table that was created
 * before it existed.
 *
 * A fresh install gets it from CREATE TABLE. The SaaS syncs every table's
 * columns on each boot, so it needs nothing from here. This routine is for a
 * WordPress install upgrading across the version that introduced it: the
 * engine writes the column when it holds a reward for review, and that write
 * fails on a table without it.
 *
 * @see \Siren\Obligations\Core\Enums\ObligationHoldReasons
 */
class AddObligationHoldReason implements UpgradeRoutine
{
    public function __construct(
        // The column sync works on the table definition itself.
        /** @phpstan-ignore phpnomad.database.concreteTableHint */
        protected ObligationsTable $table,
        protected TableUpdateStrategy $strategy
    ) {
    }

    public static function getTargetVersion(): string
    {
        return '3.6.264';
    }

    public function up(): void
    {
        try {
            $this->strategy->syncColumns($this->table);
        } catch (DatastoreErrorException $e) {
            // The table may not exist yet (fresh install). CREATE TABLE will
            // pick the column up from the definition.
        }
    }
}
