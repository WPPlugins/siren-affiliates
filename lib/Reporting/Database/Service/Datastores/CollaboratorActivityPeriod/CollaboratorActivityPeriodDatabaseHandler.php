<?php

namespace Siren\Reporting\Database\Service\Datastores\CollaboratorActivityPeriod;

use Siren\Organizations\Core\Interfaces\TenantScopingStrategy;
use Siren\Core\Interfaces\AtomicIncrementStrategy;
use Siren\Organizations\Service\Datastores\TenantScopedDatabaseDatastoreHandler;
use Siren\Organizations\Service\Traits\WithAtomicIncrement;
use Siren\Vendor\PHPNomad\Database\Providers\DatabaseServiceProvider;
use Siren\Vendor\PHPNomad\Database\Services\TableSchemaService;
use Siren\Reporting\Core\Datastores\CollaboratorActivityPeriod\Interfaces\CollaboratorActivityPeriodDatastoreHandler;
use Siren\Reporting\Core\Models\Adapters\CollaboratorActivityPeriodAdapter;
use Siren\Reporting\Core\Models\CollaboratorActivityPeriod;

/**
 * Database handler for collaborator activity period aggregates.
 *
 * @see CollaboratorActivityPeriod
 * @see CollaboratorActivityPeriodsTable
 */
class CollaboratorActivityPeriodDatabaseHandler extends TenantScopedDatabaseDatastoreHandler implements CollaboratorActivityPeriodDatastoreHandler
{
    use WithAtomicIncrement;

    public function __construct(
        DatabaseServiceProvider $serviceProvider,
        CollaboratorActivityPeriodsTable $table,
        CollaboratorActivityPeriodAdapter $adapter,
        TableSchemaService $tableSchemaService,
        TenantScopingStrategy $tenantScoping,
        AtomicIncrementStrategy $atomicIncrement
    )
    {
        $this->atomicIncrement = $atomicIncrement;
        $this->tenantScoping = $tenantScoping;
        $this->tableSchemaService = $tableSchemaService;
        $this->model = CollaboratorActivityPeriod::class;
        $this->table = $table;
        $this->modelAdapter = $adapter;
        $this->serviceProvider = $serviceProvider;
    }
}
