<?php

namespace Siren\Inbound\Service\Datastores\InboundDeliveryReceipt;

use Siren\Vendor\PHPNomad\Database\Providers\DatabaseServiceProvider;
use Siren\Vendor\PHPNomad\Database\Services\TableSchemaService;
use Siren\Inbound\Core\Datastores\InboundDeliveryReceipt\Interfaces\InboundDeliveryReceiptDatastore;
use Siren\Inbound\Core\Models\Adapters\InboundDeliveryReceiptAdapter;
use Siren\Inbound\Core\Models\InboundDeliveryReceipt;
use Siren\Organizations\Core\Interfaces\TenantScopingStrategy;
use Siren\Organizations\Service\Datastores\TenantScopedDatabaseDatastoreHandler;

/**
 * Tenant-scoped database storage for delivery receipts.
 */
class InboundDeliveryReceiptDatabaseDatastoreHandler extends TenantScopedDatabaseDatastoreHandler implements InboundDeliveryReceiptDatastore
{
    public function __construct(
        DatabaseServiceProvider       $serviceProvider,
        InboundDeliveryReceiptsTable  $table,
        InboundDeliveryReceiptAdapter $adapter,
        TableSchemaService            $tableSchemaService,
        TenantScopingStrategy         $tenantScoping
    ) {
        $this->tenantScoping = $tenantScoping;
        $this->tableSchemaService = $tableSchemaService;
        $this->model = InboundDeliveryReceipt::class;
        $this->table = $table;
        $this->modelAdapter = $adapter;
        $this->serviceProvider = $serviceProvider;
    }
}
