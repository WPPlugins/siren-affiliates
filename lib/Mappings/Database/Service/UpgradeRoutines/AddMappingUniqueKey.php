<?php

namespace Siren\Mappings\Database\Service\UpgradeRoutines;

use Siren\Vendor\PHPNomad\Database\Factories\Index;
use Siren\Vendor\PHPNomad\Database\Interfaces\TableUpdateStrategy;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Update\Interfaces\UpgradeRoutine;
use Siren\Core\Interfaces\UniqueIndexSyncStrategy;
use Siren\Mappings\Core\Models\Mapping;
use Siren\Mappings\Database\Service\Datastores\Mapping\MappingsTable;

/**
 * Adds the `uniqueKey` column and its UNIQUE index to a `mappings` table that
 * was created before they existed.
 *
 * A fresh install gets both from CREATE TABLE. An existing one needs two
 * steps, because the framework's column sync does not manage indices:
 *
 *  1. {@see TableUpdateStrategy::syncColumns()} adds the column.
 *  2. {@see UniqueIndexSyncStrategy} adds the index when it is missing.
 *
 * Existing rows cannot violate the new index. The column is added as NULL on
 * every one of them, a UNIQUE index ignores NULLs, and nothing here fills the
 * column in. So this needs no look at the data first and no cleanup, even on a
 * table that already holds two mappings for one order. Those stay as they
 * are. Orders recorded from now on store a key, and an older order is found
 * by its mapping before a second transaction is attempted.
 *
 * Safe to run more than once. WordPress runs it through its versioned
 * upgrades. The SaaS has no version gate and runs it on every boot, after its
 * column sync.
 *
 * @see \Siren\Mappings\Core\Models\Mapping::uniqueKeyFor()
 * @see \Siren\Transactions\Core\Services\TransactionCreateService::maybeCreateTransaction()
 */
class AddMappingUniqueKey implements UpgradeRoutine
{
    public function __construct(
        // The column and index sync work on the table definition itself.
        /** @phpstan-ignore phpnomad.database.concreteTableHint */
        protected MappingsTable $table,
        protected TableUpdateStrategy $strategy,
        protected UniqueIndexSyncStrategy $indexSync
    ) {
    }

    public static function getTargetVersion(): string
    {
        return '3.6.20';
    }

    public function up(): void
    {
        try {
            $this->strategy->syncColumns($this->table);
        } catch (DatastoreErrorException $e) {
            // The table may not exist yet (fresh install). CREATE TABLE will
            // pick up the column and the index from the definition.
            return;
        }

        $this->indexSync->addUniqueIndexIfMissing(
            $this->table->getName(),
            Mapping::UNIQUE_KEY_INDEX,
            $this->indexColumns()
        );
    }

    /**
     * The columns of the unique index as the table defines it, so the index
     * added here is the one a fresh install creates. On the SaaS that is
     * orgId and uniqueKey. On WordPress it is uniqueKey alone.
     *
     * @return string[]
     */
    protected function indexColumns(): array
    {
        /** @var Index $index */
        foreach ($this->table->getIndices() as $index) {
            if ($index->getName() === Mapping::UNIQUE_KEY_INDEX) {
                return $index->getColumns();
            }
        }

        return ['uniqueKey'];
    }
}
