<?php

namespace Siren\Inbound\Service\Datastores\InboundPendingRefund;

use Siren\Vendor\PHPNomad\Database\Providers\DatabaseServiceProvider;
use Siren\Vendor\PHPNomad\Database\Services\TableSchemaService;
use Siren\Inbound\Core\Datastores\InboundPendingRefund\Interfaces\InboundPendingRefundDatastore;
use Siren\Inbound\Core\Models\Adapters\InboundPendingRefundAdapter;
use Siren\Inbound\Core\Models\InboundPendingRefund;
use Siren\Organizations\Core\Interfaces\TenantScopingStrategy;
use Siren\Organizations\Service\Datastores\TenantScopedDatabaseDatastoreHandler;

/**
 * Tenant-scoped database storage for pending refunds.
 */
class InboundPendingRefundDatabaseDatastoreHandler extends TenantScopedDatabaseDatastoreHandler implements InboundPendingRefundDatastore
{
    public function __construct(
        DatabaseServiceProvider    $serviceProvider,
        InboundPendingRefundsTable $table,
        InboundPendingRefundAdapter $adapter,
        TableSchemaService         $tableSchemaService,
        TenantScopingStrategy      $tenantScoping
    ) {
        $this->tenantScoping = $tenantScoping;
        $this->tableSchemaService = $tableSchemaService;
        $this->model = InboundPendingRefund::class;
        $this->table = $table;
        $this->modelAdapter = $adapter;
        $this->serviceProvider = $serviceProvider;
    }
}
