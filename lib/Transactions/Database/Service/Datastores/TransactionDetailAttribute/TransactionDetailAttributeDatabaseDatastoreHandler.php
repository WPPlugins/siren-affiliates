<?php

namespace Siren\Transactions\Database\Service\Datastores\TransactionDetailAttribute;

use Siren\Organizations\Core\Interfaces\TenantScopingStrategy;
use Siren\Organizations\Service\Datastores\TenantScopedDatabaseDatastoreHandler;
use Siren\Vendor\PHPNomad\Database\Providers\DatabaseServiceProvider;
use Siren\Vendor\PHPNomad\Database\Services\TableSchemaService;
use Siren\Transactions\Core\Datastores\TransactionDetailAttribute\Interfaces\TransactionDetailAttributeDatastoreHandler;
use Siren\Transactions\Core\Models\Adapters\TransactionDetailAttributeAdapter;
use Siren\Transactions\Core\Models\TransactionDetailAttribute;

class TransactionDetailAttributeDatabaseDatastoreHandler extends TenantScopedDatabaseDatastoreHandler implements TransactionDetailAttributeDatastoreHandler
{

    public function __construct(
        DatabaseServiceProvider $serviceProvider,
        TransactionDetailAttributesTable $table,
        TransactionDetailAttributeAdapter $adapter,
        TableSchemaService $tableSchemaService,
        TenantScopingStrategy $tenantScoping
    )
    {
        $this->tenantScoping = $tenantScoping;
        $this->tableSchemaService = $tableSchemaService;
        $this->model = TransactionDetailAttribute::class;
        $this->table = $table;
        $this->modelAdapter = $adapter;
        $this->serviceProvider = $serviceProvider;
    }
}