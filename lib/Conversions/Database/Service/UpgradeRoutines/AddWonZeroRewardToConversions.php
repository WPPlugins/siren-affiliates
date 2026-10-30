<?php

namespace Siren\Conversions\Database\Service\UpgradeRoutines;

use Siren\Vendor\PHPNomad\Database\Interfaces\TableUpdateStrategy;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Update\Interfaces\UpgradeRoutine;
use Siren\Conversions\Database\Service\Datastores\Conversion\ConversionsTable;

/**
 * Adds the `wonZeroReward` column to `conversions` on installs that predate it.
 *
 * The engine creates no obligation for a reward that comes to nothing, so the
 * column records that the engagement won it, and the sale's renewals still pay
 * the collaborator. Existing rows keep 0. A conversion that won before this
 * version has an obligation, even one of nothing, and that still counts as the
 * win, so no existing row needs a value.
 *
 * SaaS syncs every table's columns on boot and does not need this routine.
 * WordPress runs it once when the plugin reaches the target version.
 *
 * @see \Siren\Conversions\Core\Models\Conversion::wonZeroReward()
 */
class AddWonZeroRewardToConversions implements UpgradeRoutine
{
    public function __construct(
        // The column sync works on the table definition itself.
        /** @phpstan-ignore phpnomad.database.concreteTableHint */
        protected ConversionsTable $table,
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
            // The table does not exist yet. CREATE TABLE will include the column.
        }
    }
}
