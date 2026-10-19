<?php

namespace Siren\Inbound\Service\Datastores\InboundHeldOrder;

use Siren\Vendor\PHPNomad\Database\Providers\DatabaseServiceProvider;
use Siren\Vendor\PHPNomad\Database\Services\TableSchemaService;
use Siren\Inbound\Core\Datastores\InboundHeldOrder\Interfaces\InboundHeldOrderDatastore;
use Siren\Inbound\Core\Models\Adapters\InboundHeldOrderAdapter;
use Siren\Inbound\Core\Models\InboundHeldOrder;
use Siren\Organizations\Core\Interfaces\TenantScopingStrategy;
use Siren\Organizations\Service\Datastores\TenantScopedDatabaseDatastoreHandler;

/**
 * Tenant-scoped database storage for held orders.
 */
class InboundHeldOrderDatabaseDatastoreHandler extends TenantScopedDatabaseDatastoreHandler implements InboundHeldOrderDatastore
{
    public function __construct(
        DatabaseServiceProvider $serviceProvider,
        InboundHeldOrdersTable  $table,
        InboundHeldOrderAdapter $adapter,
        TableSchemaService      $tableSchemaService,
        TenantScopingStrategy   $tenantScoping
    ) {
        $this->tenantScoping = $tenantScoping;
        $this->tableSchemaService = $tableSchemaService;
        $this->model = InboundHeldOrder::class;
        $this->table = $table;
        $this->modelAdapter = $adapter;
        $this->serviceProvider = $serviceProvider;
    }
}
