<?php

namespace Siren\Products\Database\Service\Datastores\Product;

use Siren\Vendor\PHPNomad\Database\Providers\DatabaseServiceProvider;
use Siren\Vendor\PHPNomad\Database\Services\TableSchemaService;
use Siren\Products\Core\Datastores\Product\Interfaces\ProductDatastoreHandler;
use Siren\Products\Core\Models\Adapters\ProductAdapter;
use Siren\Products\Core\Models\Product;
use Siren\Organizations\Core\Interfaces\TenantScopingStrategy;
use Siren\Organizations\Service\Datastores\TenantScopedDatabaseDatastoreHandler;

class ProductDatabaseDatastoreHandler extends TenantScopedDatabaseDatastoreHandler implements ProductDatastoreHandler
{
    public function __construct(
        DatabaseServiceProvider $serviceProvider,
        ProductsTable $table,
        ProductAdapter $adapter,
        TableSchemaService $tableSchemaService,
        TenantScopingStrategy $tenantScoping
    ) {
        $this->tenantScoping = $tenantScoping;
        $this->tableSchemaService = $tableSchemaService;
        $this->model = Product::class;
        $this->table = $table;
        $this->modelAdapter = $adapter;
        $this->serviceProvider = $serviceProvider;
    }
}
