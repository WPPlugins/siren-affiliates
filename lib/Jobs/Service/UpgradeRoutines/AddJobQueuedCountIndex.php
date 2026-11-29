<?php

namespace Siren\Jobs\Service\UpgradeRoutines;

use Siren\Vendor\PHPNomad\Database\Factories\Index;
use Siren\Vendor\PHPNomad\Update\Interfaces\UpgradeRoutine;
use Siren\Core\Interfaces\UniqueIndexSyncStrategy;
use Siren\Jobs\Service\Datastores\Job\JobsTable;

/**
 * Adds {@see JobsTable::QUEUED_COUNT_INDEX} to a `jobs` table that was created
 * before it existed.
 *
 * A fresh install gets it from CREATE TABLE. The framework's column sync does
 * not manage indices, so an existing table gets it here. It is a plain index,
 * so no existing row can refuse it.
 *
 * Safe to run more than once. WordPress runs it through its versioned
 * upgrades. The SaaS has no version gate and runs it on every boot.
 */
class AddJobQueuedCountIndex implements UpgradeRoutine
{
    public function __construct(
        // The index sync works on the table definition itself.
        /** @phpstan-ignore phpnomad.database.concreteTableHint */
        protected JobsTable $table,
        protected UniqueIndexSyncStrategy $indexSync
    ) {
    }

    public static function getTargetVersion(): string
    {
        return '3.6.271';
    }

    public function up(): void
    {
        /** @var Index $index */
        foreach ($this->table->getIndices() as $index) {
            if ($index->getName() === JobsTable::QUEUED_COUNT_INDEX) {
                // The columns as the table defines them, so the index added
                // here is the one a fresh install creates. On the SaaS they
                // lead with orgId.
                $this->indexSync->addIndexIfMissing($this->table->getName(), JobsTable::QUEUED_COUNT_INDEX, $index->getColumns());
            }
        }
    }
}
