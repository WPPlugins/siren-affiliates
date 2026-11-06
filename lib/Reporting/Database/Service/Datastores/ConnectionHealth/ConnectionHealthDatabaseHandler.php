<?php

namespace Siren\Reporting\Database\Service\Datastores\ConnectionHealth;

use Siren\Vendor\PHPNomad\Database\Providers\DatabaseServiceProvider;
use Siren\Vendor\PHPNomad\Database\Services\TableSchemaService;
use Siren\Organizations\Core\Interfaces\TenantScopingStrategy;
use Siren\Organizations\Service\Datastores\TenantScopedDatabaseDatastoreHandler;
use Siren\Reporting\Core\Datastores\ConnectionHealth\Interfaces\ConnectionHealthDatastoreHandler;
use Siren\Reporting\Core\Models\Adapters\ConnectionHealthAdapter;
use Siren\Reporting\Core\Models\ConnectionHealth;

/**
 * Database handler for the connection health records.
 *
 * @see ConnectionHealthTable
 */
class ConnectionHealthDatabaseHandler extends TenantScopedDatabaseDatastoreHandler implements ConnectionHealthDatastoreHandler
{
    public function __construct(
        DatabaseServiceProvider $serviceProvider,
        ConnectionHealthTable $table,
        ConnectionHealthAdapter $adapter,
        TableSchemaService $tableSchemaService,
        TenantScopingStrategy $tenantScoping
    ) {
        $this->tenantScoping = $tenantScoping;
        $this->tableSchemaService = $tableSchemaService;
        $this->model = ConnectionHealth::class;
        $this->table = $table;
        $this->modelAdapter = $adapter;
        $this->serviceProvider = $serviceProvider;
    }
}
