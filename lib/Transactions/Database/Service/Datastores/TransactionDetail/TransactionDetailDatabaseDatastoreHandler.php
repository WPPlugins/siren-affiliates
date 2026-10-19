<?php

namespace Siren\Transactions\Database\Service\Datastores\TransactionDetail;

use Siren\Organizations\Core\Interfaces\TenantScopingStrategy;
use Siren\Organizations\Service\Datastores\TenantScopedDatabaseDatastoreHandler;
use Siren\Vendor\PHPNomad\Database\Providers\DatabaseServiceProvider;
use Siren\Vendor\PHPNomad\Database\Services\TableSchemaService;
use Siren\Transactions\Core\Datastores\TransactionDetail\Interfaces\TransactionDetailDatastoreHandler;
use Siren\Transactions\Core\Models\Adapters\TransactionDetailAdapter;
use Siren\Transactions\Core\Models\TransactionDetail;

class TransactionDetailDatabaseDatastoreHandler extends TenantScopedDatabaseDatastoreHandler implements TransactionDetailDatastoreHandler
{

    public function __construct(
        DatabaseServiceProvider $serviceProvider,
        TransactionDetailsTable $table,
        TransactionDetailAdapter $adapter,
        TableSchemaService $tableSchemaService,
        TenantScopingStrategy $tenantScoping
    )
    {
        $this->tenantScoping = $tenantScoping;
        $this->tableSchemaService = $tableSchemaService;
        $this->model = TransactionDetail::class;
        $this->table = $table;
        $this->modelAdapter = $adapter;
        $this->serviceProvider = $serviceProvider;
    }
}