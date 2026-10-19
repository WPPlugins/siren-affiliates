<?php

namespace Siren\Mappings\Database\Service\UpgradeRoutines;

use Siren\Vendor\PHPNomad\Database\Interfaces\QueryStrategy;
use Siren\Vendor\PHPNomad\Database\Interfaces\TableUpdateStrategy;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Update\Interfaces\UpgradeRoutine;
use Siren\Mappings\Database\Service\Datastores\Mapping\MappingsTable;

class UpdateMappingTableSchema implements UpgradeRoutine
{
    protected QueryStrategy $query;
    protected MappingsTable $table;
    protected TableUpdateStrategy $strategy;

    public function __construct(
        QueryStrategy       $query,
        MappingsTable       $table,
        TableUpdateStrategy $strategy
    )
    {
        $this->strategy = $strategy;
        $this->table = $table;
        $this->query = $query;
    }

    public static function getTargetVersion(): string
    {
        return '1.3.0';
    }

    /**
     * Upgrades the mapping table schema and migrates legacy 'complete' status values to null.
     *
     * Synchronizes table columns to match the current schema definition, then updates any existing 'complete' status values to null for consistency with the new data model.
     *
     * @return void
     *
     * @see TableUpdateStrategy::syncColumns()
     */
    public function up(): void
    {
        try {
            $this->strategy->syncColumns($this->table);
            $this->query->update($this->table, ['status' => null], ['status' => 'complete']);
        } catch (DatastoreErrorException $e) {
            // Table may not exist yet (e.g., fresh install or Plugin Check environment).
        }
    }
}


