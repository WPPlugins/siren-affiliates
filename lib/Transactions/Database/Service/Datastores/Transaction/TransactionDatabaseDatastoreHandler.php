<?php

namespace Siren\Transactions\Database\Service\Datastores\Transaction;

use Siren\Organizations\Core\Interfaces\TenantScopingStrategy;
use Siren\Organizations\Service\Datastores\TenantScopedDatabaseDatastoreHandler;
use Siren\Vendor\PHPNomad\Database\Providers\DatabaseServiceProvider;
use Siren\Vendor\PHPNomad\Database\Services\TableSchemaService;
use Siren\Transactions\Core\Datastores\Transaction\Interfaces\TransactionDatastoreHandler;
use Siren\Transactions\Core\Models\Adapters\TransactionAdapter;
use Siren\Transactions\Core\Models\Transaction;

class TransactionDatabaseDatastoreHandler extends TenantScopedDatabaseDatastoreHandler implements TransactionDatastoreHandler
{

    public function __construct(
        DatabaseServiceProvider $serviceProvider,
        TransactionsTable $table,
        TransactionAdapter $adapter,
        TableSchemaService $tableSchemaService,
        TenantScopingStrategy $tenantScoping
    )
    {
        $this->tenantScoping = $tenantScoping;
        $this->tableSchemaService = $tableSchemaService;
        $this->model = Transaction::class;
        $this->table = $table;
        $this->modelAdapter = $adapter;
        $this->serviceProvider = $serviceProvider;
    }
}