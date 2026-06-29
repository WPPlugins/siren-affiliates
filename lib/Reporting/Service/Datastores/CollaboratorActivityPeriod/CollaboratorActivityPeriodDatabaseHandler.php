<?php

namespace Siren\Reporting\Service\Datastores\CollaboratorActivityPeriod;

use Siren\Organizations\Core\Interfaces\TenantScopingStrategy;
use Siren\Organizations\Service\Datastores\TenantScopedDatabaseDatastoreHandler;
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

    public function __construct(
        DatabaseServiceProvider $serviceProvider,
        CollaboratorActivityPeriodsTable $table,
        CollaboratorActivityPeriodAdapter $adapter,
        TableSchemaService $tableSchemaService,
        TenantScopingStrategy $tenantScoping
    )
    {
        $this->tenantScoping = $tenantScoping;
        $this->tableSchemaService = $tableSchemaService;
        $this->model = CollaboratorActivityPeriod::class;
        $this->table = $table;
        $this->modelAdapter = $adapter;
        $this->serviceProvider = $serviceProvider;
    }
}
