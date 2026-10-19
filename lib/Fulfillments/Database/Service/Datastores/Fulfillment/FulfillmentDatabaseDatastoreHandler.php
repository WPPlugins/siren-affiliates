<?php

namespace Siren\Fulfillments\Database\Service\Datastores\Fulfillment;

use Siren\Organizations\Core\Interfaces\TenantScopingStrategy;
use Siren\Organizations\Service\Datastores\TenantScopedDatabaseDatastoreHandler;
use Siren\Vendor\PHPNomad\Database\Providers\DatabaseServiceProvider;
use Siren\Vendor\PHPNomad\Database\Services\TableSchemaService;
use Siren\Fulfillments\Core\Datastores\Fulfillment\Interfaces\FulfillmentDatastoreHandler;
use Siren\Fulfillments\Core\Models\Adapters\FulfillmentAdapter;
use Siren\Fulfillments\Core\Models\Fulfillment;

class FulfillmentDatabaseDatastoreHandler extends TenantScopedDatabaseDatastoreHandler implements FulfillmentDatastoreHandler
{

    public function __construct(
        DatabaseServiceProvider $serviceProvider,
        FulfillmentsTable $table,
        FulfillmentAdapter $adapter,
        TableSchemaService $tableSchemaService,
        TenantScopingStrategy $tenantScoping
    )
    {
        $this->tenantScoping = $tenantScoping;
        $this->tableSchemaService = $tableSchemaService;
        $this->model = Fulfillment::class;
        $this->table = $table;
        $this->modelAdapter = $adapter;
        $this->serviceProvider = $serviceProvider;
    }
}