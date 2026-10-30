<?php

namespace Siren\Obligations\Database\Service\UpgradeRoutines;

use Siren\Vendor\PHPNomad\Database\Interfaces\TableUpdateStrategy;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Update\Interfaces\UpgradeRoutine;
use Siren\Obligations\Database\Service\Datastores\Obligation\ObligationsTable;

/**
 * Drops the `heldForProperty` column, and its index, from a `obligations` table that
 * was created while a store's migration held its imported store credit for
 * approval.
 *
 * A migration now imports store credit with the statuses it had on the site, so
 * nothing reads or writes the column. The table definition no longer carries
 * it, and the column sync removes what the definition lacks. A fresh install
 * never had it, and the SaaS syncs every table's columns on each boot, so
 * this routine is for a WordPress install upgrading across the version that
 * removed it.
 */
class DropImportedCreditHoldFromObligations implements UpgradeRoutine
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
        return '3.6.263';
    }

    public function up(): void
    {
        try {
            $this->strategy->syncColumns($this->table);
        } catch (DatastoreErrorException $e) {
            // The table may not exist yet (fresh install), and a fresh table
            // never had the column.
        }
    }
}
