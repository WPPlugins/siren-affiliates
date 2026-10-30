<?php

namespace Siren\Fulfillments\Database\Service\UpgradeRoutines;

use Siren\Vendor\PHPNomad\Database\Interfaces\TableUpdateStrategy;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Update\Interfaces\UpgradeRoutine;
use Siren\Fulfillments\Database\Service\Datastores\Payout\PayoutsTable;

/**
 * Adds the `waitingReason` and `dateWaiting` columns to a `payouts` table
 * that was created before they existed.
 *
 * A fresh install gets both from CREATE TABLE. The SaaS syncs every table's
 * columns on each boot, so it needs nothing from here. This routine is for a
 * WordPress install upgrading across the version that introduced them: the
 * automatic payout path writes both when a payout waits on its collaborator,
 * and that write fails on a table without them.
 *
 * @see \Siren\Fulfillments\Core\Enums\PayoutWaitingReasons
 */
class AddPayoutWaitingColumns implements UpgradeRoutine
{
    public function __construct(
        // The column sync works on the table definition itself.
        /** @phpstan-ignore phpnomad.database.concreteTableHint */
        protected PayoutsTable $table,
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
            // pick both columns up from the definition.
        }
    }
}
