<?php

namespace Siren\Jobs\Service\UpgradeRoutines;

use Siren\Vendor\PHPNomad\Database\Factories\Index;
use Siren\Vendor\PHPNomad\Database\Interfaces\TableUpdateStrategy;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Update\Interfaces\UpgradeRoutine;
use Siren\Core\Interfaces\UniqueIndexSyncStrategy;
use Siren\Jobs\Service\Datastores\Job\JobsTable;

/**
 * Adds the retry columns (`attempts`, `nextAttemptDate`), the `idempotencyKey`
 * column and its UNIQUE index to a `jobs` table from before them.
 *
 * A fresh install gets all of them from CREATE TABLE. An existing one needs
 * two steps, because the framework's column sync does not manage indices:
 *
 *  1. {@see TableUpdateStrategy::syncColumns()} adds the columns.
 *  2. {@see UniqueIndexSyncStrategy} adds the index when it is missing.
 *
 * No existing row can refuse the index. The key is added as NULL on every
 * one, and a UNIQUE index ignores NULLs.
 *
 * Safe to run more than once. WordPress runs it through its versioned
 * upgrades. The SaaS has no version gate and runs it on every boot, after its
 * column sync.
 */
class AddJobRetryColumns implements UpgradeRoutine
{
    public function __construct(
        // The column and index sync work on the table definition itself.
        /** @phpstan-ignore phpnomad.database.concreteTableHint */
        protected JobsTable $table,
        protected TableUpdateStrategy $strategy,
        protected UniqueIndexSyncStrategy $indexSync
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
            // The table may not exist yet (fresh install). CREATE TABLE will
            // pick up the columns and the index from the definition.
            return;
        }

        $this->indexSync->addUniqueIndexIfMissing(
            $this->table->getName(),
            JobsTable::IDEMPOTENCY_KEY_INDEX,
            $this->indexColumns()
        );
    }

    /**
     * The columns of the unique index as the table defines it, so the index
     * added here is the one a fresh install creates. On the SaaS that is
     * orgId and idempotencyKey. On WordPress it is idempotencyKey alone.
     *
     * @return string[]
     */
    protected function indexColumns(): array
    {
        /** @var Index $index */
        foreach ($this->table->getIndices() as $index) {
            if ($index->getName() === JobsTable::IDEMPOTENCY_KEY_INDEX) {
                return $index->getColumns();
            }
        }

        return ['idempotencyKey'];
    }
}
