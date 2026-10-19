<?php

namespace Siren\EngineActivity\Service\Datastores\EngineActivityPeriod;

use Siren\Vendor\PHPNomad\Database\Providers\DatabaseServiceProvider;
use Siren\Vendor\PHPNomad\Database\Services\TableSchemaService;
use Siren\EngineActivity\Core\Datastores\EngineActivityPeriod\Interfaces\EngineActivityPeriodDatastoreHandler;
use Siren\EngineActivity\Core\Models\Adapters\EngineActivityPeriodAdapter;
use Siren\EngineActivity\Core\Models\EngineActivityPeriod;
use Siren\Organizations\Core\Interfaces\TenantScopingStrategy;
use Siren\Core\Interfaces\AtomicIncrementStrategy;
use Siren\Organizations\Service\Datastores\TenantScopedDatabaseDatastoreHandler;
use Siren\Organizations\Service\Traits\WithAtomicIncrement;

/**
 * Database handler for engine-activity period aggregates.
 *
 * Tenant-scoped: reads and writes are bound to the current org.
 *
 * @see EngineActivityPeriod
 * @see EngineActivityPeriodsTable
 */
class EngineActivityPeriodDatabaseHandler extends TenantScopedDatabaseDatastoreHandler implements EngineActivityPeriodDatastoreHandler
{
    use WithAtomicIncrement;

    public function __construct(
        DatabaseServiceProvider    $serviceProvider,
        EngineActivityPeriodsTable $table,
        EngineActivityPeriodAdapter $adapter,
        TableSchemaService         $tableSchemaService,
        TenantScopingStrategy      $tenantScoping,
        AtomicIncrementStrategy    $atomicIncrement
    ) {
        $this->atomicIncrement = $atomicIncrement;
        $this->tenantScoping = $tenantScoping;
        $this->tableSchemaService = $tableSchemaService;
        $this->model = EngineActivityPeriod::class;
        $this->table = $table;
        $this->modelAdapter = $adapter;
        $this->serviceProvider = $serviceProvider;
    }
}
