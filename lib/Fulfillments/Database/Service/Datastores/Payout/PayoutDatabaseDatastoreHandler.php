<?php

namespace Siren\Fulfillments\Database\Service\Datastores\Payout;

use Siren\Organizations\Core\Interfaces\TenantScopingStrategy;
use Siren\Organizations\Service\Datastores\TenantScopedDatabaseDatastoreHandler;
use Siren\Vendor\PHPNomad\Database\Providers\DatabaseServiceProvider;
use Siren\Vendor\PHPNomad\Database\Services\TableSchemaService;
use Siren\Fulfillments\Core\Datastores\Payout\Interfaces\PayoutDatastoreHandler;
use Siren\Fulfillments\Core\Models\Adapters\PayoutAdapter;
use Siren\Fulfillments\Core\Models\Payout;

class PayoutDatabaseDatastoreHandler extends TenantScopedDatabaseDatastoreHandler implements PayoutDatastoreHandler
{

    public function __construct(
        DatabaseServiceProvider $serviceProvider,
        PayoutsTable $table,
        PayoutAdapter $adapter,
        TableSchemaService $tableSchemaService,
        TenantScopingStrategy $tenantScoping
    )
    {
        $this->tenantScoping = $tenantScoping;
        $this->tableSchemaService = $tableSchemaService;
        $this->model = Payout::class;
        $this->table = $table;
        $this->modelAdapter = $adapter;
        $this->serviceProvider = $serviceProvider;
    }
}