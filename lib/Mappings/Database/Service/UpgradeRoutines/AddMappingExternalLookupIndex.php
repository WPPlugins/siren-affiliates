<?php

namespace Siren\Mappings\Database\Service\UpgradeRoutines;

use Siren\Vendor\PHPNomad\Database\Factories\Index;
use Siren\Vendor\PHPNomad\Update\Interfaces\UpgradeRoutine;
use Siren\Core\Interfaces\UniqueIndexSyncStrategy;
use Siren\Mappings\Core\Models\Mapping;
use Siren\Mappings\Database\Service\Datastores\Mapping\MappingsTable;

/**
 * Adds {@see Mapping::EXTERNAL_LOOKUP_INDEX} to a `mappings` table that was
 * created before it existed.
 *
 * A fresh install gets it from CREATE TABLE. The framework's column sync does
 * not manage indices, so an existing table gets it here. It is a plain index,
 * so no existing row can refuse it.
 *
 * Safe to run more than once. WordPress runs it through its versioned
 * upgrades. The SaaS has no version gate and runs it on every boot, under the
 * install lock.
 */
class AddMappingExternalLookupIndex implements UpgradeRoutine
{
    public function __construct(
        // The index sync works on the table definition itself.
        /** @phpstan-ignore phpnomad.database.concreteTableHint */
        protected MappingsTable $table,
        protected UniqueIndexSyncStrategy $indexSync
    ) {
    }

    public static function getTargetVersion(): string
    {
        return '3.6.266';
    }

    public function up(): void
    {
        /** @var Index $index */
        foreach ($this->table->getIndices() as $index) {
            if ($index->getName() === Mapping::EXTERNAL_LOOKUP_INDEX) {
                // The columns as the table defines them, so the index added
                // here is the one a fresh install creates. On the SaaS they
                // lead with orgId.
                $this->indexSync->addIndexIfMissing($this->table->getName(), Mapping::EXTERNAL_LOOKUP_INDEX, $index->getColumns());
            }
        }
    }
}
