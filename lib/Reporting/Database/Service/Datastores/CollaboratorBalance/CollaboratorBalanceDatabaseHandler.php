<?php

namespace Siren\Reporting\Database\Service\Datastores\CollaboratorBalance;

use Siren\Organizations\Core\Interfaces\TenantScopingStrategy;
use Siren\Organizations\Service\Datastores\TenantScopedDatabaseDatastoreHandler;
use Siren\Vendor\PHPNomad\Database\Providers\DatabaseServiceProvider;
use Siren\Vendor\PHPNomad\Database\Services\TableSchemaService;
use Siren\Reporting\Core\Datastores\CollaboratorBalance\Interfaces\CollaboratorBalanceDatastoreHandler;
use Siren\Reporting\Core\Models\Adapters\CollaboratorBalanceAdapter;
use Siren\Reporting\Core\Models\CollaboratorBalance;

/**
 * Database handler for collaborator balance aggregates.
 *
 * @see CollaboratorBalance
 * @see CollaboratorBalancesTable
 */
class CollaboratorBalanceDatabaseHandler extends TenantScopedDatabaseDatastoreHandler implements CollaboratorBalanceDatastoreHandler
{

    public function __construct(
        DatabaseServiceProvider $serviceProvider,
        CollaboratorBalancesTable $table,
        CollaboratorBalanceAdapter $adapter,
        TableSchemaService $tableSchemaService,
        TenantScopingStrategy $tenantScoping
    )
    {
        $this->tenantScoping = $tenantScoping;
        $this->tableSchemaService = $tableSchemaService;
        $this->model = CollaboratorBalance::class;
        $this->table = $table;
        $this->modelAdapter = $adapter;
        $this->serviceProvider = $serviceProvider;
    }
}
