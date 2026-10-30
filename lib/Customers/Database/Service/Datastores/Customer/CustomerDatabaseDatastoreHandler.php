<?php

namespace Siren\Customers\Database\Service\Datastores\Customer;

use Siren\Vendor\PHPNomad\Database\Providers\DatabaseServiceProvider;
use Siren\Vendor\PHPNomad\Database\Services\TableSchemaService;
use Siren\Customers\Core\Datastores\Customer\Interfaces\CustomerDatastoreHandler;
use Siren\Customers\Core\Models\Adapters\CustomerAdapter;
use Siren\Customers\Core\Models\Customer;
use Siren\Organizations\Core\Interfaces\TenantScopingStrategy;
use Siren\Organizations\Service\Datastores\TenantScopedDatabaseDatastoreHandler;

class CustomerDatabaseDatastoreHandler extends TenantScopedDatabaseDatastoreHandler implements CustomerDatastoreHandler
{
    public function __construct(
        DatabaseServiceProvider $serviceProvider,
        CustomersTable $table,
        CustomerAdapter $adapter,
        TableSchemaService $tableSchemaService,
        TenantScopingStrategy $tenantScoping
    ) {
        $this->tenantScoping = $tenantScoping;
        $this->tableSchemaService = $tableSchemaService;
        $this->model = Customer::class;
        $this->table = $table;
        $this->modelAdapter = $adapter;
        $this->serviceProvider = $serviceProvider;
    }
}
