<?php

namespace Siren\Inbound\Service\Datastores\InboundTestDelivery;

use Siren\Vendor\PHPNomad\Database\Providers\DatabaseServiceProvider;
use Siren\Vendor\PHPNomad\Database\Services\TableSchemaService;
use Siren\Inbound\Core\Datastores\InboundTestDelivery\Interfaces\InboundTestDeliveryDatastore;
use Siren\Inbound\Core\Models\Adapters\InboundTestDeliveryAdapter;
use Siren\Inbound\Core\Models\InboundTestDelivery;
use Siren\Organizations\Core\Interfaces\TenantScopingStrategy;
use Siren\Organizations\Service\Datastores\TenantScopedDatabaseDatastoreHandler;

/**
 * @see \Siren\Inbound\Core\Datastores\InboundTestDelivery\Interfaces\InboundTestDeliveryDatastore
 */
class InboundTestDeliveryDatabaseDatastoreHandler extends TenantScopedDatabaseDatastoreHandler implements InboundTestDeliveryDatastore
{
    public function __construct(
        DatabaseServiceProvider $serviceProvider,
        InboundTestDeliveriesTable  $table,
        InboundTestDeliveryAdapter $adapter,
        TableSchemaService      $tableSchemaService,
        TenantScopingStrategy   $tenantScoping
    ) {
        $this->tenantScoping = $tenantScoping;
        $this->tableSchemaService = $tableSchemaService;
        $this->model = InboundTestDelivery::class;
        $this->table = $table;
        $this->modelAdapter = $adapter;
        $this->serviceProvider = $serviceProvider;
    }
}
