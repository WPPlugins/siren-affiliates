<?php

namespace Siren\Reporting\Service\Datastores\CollaboratorEarningsPeriod;

use Siren\Organizations\Core\Interfaces\TenantScopingStrategy;
use Siren\Organizations\Service\Datastores\TenantScopedDatabaseDatastoreHandler;
use Siren\Vendor\PHPNomad\Database\Providers\DatabaseServiceProvider;
use Siren\Vendor\PHPNomad\Database\Services\TableSchemaService;
use Siren\Reporting\Core\Datastores\CollaboratorEarningsPeriod\Interfaces\CollaboratorEarningsPeriodDatastoreHandler;
use Siren\Reporting\Core\Models\Adapters\CollaboratorEarningsPeriodAdapter;
use Siren\Reporting\Core\Models\CollaboratorEarningsPeriod;

/**
 * Database handler for collaborator earnings period aggregates.
 *
 * @see CollaboratorEarningsPeriod
 * @see CollaboratorEarningsPeriodsTable
 */
class CollaboratorEarningsPeriodDatabaseHandler extends TenantScopedDatabaseDatastoreHandler implements CollaboratorEarningsPeriodDatastoreHandler
{

    public function __construct(
        DatabaseServiceProvider $serviceProvider,
        CollaboratorEarningsPeriodsTable $table,
        CollaboratorEarningsPeriodAdapter $adapter,
        TableSchemaService $tableSchemaService,
        TenantScopingStrategy $tenantScoping
    )
    {
        $this->tenantScoping = $tenantScoping;
        $this->tableSchemaService = $tableSchemaService;
        $this->model = CollaboratorEarningsPeriod::class;
        $this->table = $table;
        $this->modelAdapter = $adapter;
        $this->serviceProvider = $serviceProvider;
    }
}
