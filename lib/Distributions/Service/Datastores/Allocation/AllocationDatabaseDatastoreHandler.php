<?php

namespace Siren\Distributions\Service\Datastores\Allocation;

use Siren\Organizations\Core\Interfaces\TenantScopingStrategy;
use Siren\Organizations\Service\Datastores\TenantScopedDatabaseDatastoreHandler;
use Siren\Vendor\PHPNomad\Database\Providers\DatabaseServiceProvider;
use Siren\Vendor\PHPNomad\Database\Services\TableSchemaService;
use Siren\Distributions\Core\Datastores\Allocation\Interfaces\AllocationDatastoreHandler;
use Siren\Distributions\Core\Models\Adapters\AllocationAdapter;
use Siren\Distributions\Core\Models\Allocation;
use Siren\Distributions\Service\Datastores\Allocation\AllocationsTable;

class AllocationDatabaseDatastoreHandler extends TenantScopedDatabaseDatastoreHandler implements AllocationDatastoreHandler
{

    public function __construct(
        DatabaseServiceProvider $serviceProvider,
        AllocationsTable $table,
        AllocationAdapter $adapter,
        TableSchemaService $tableSchemaService,
        TenantScopingStrategy $tenantScoping
    )
    {
        $this->tenantScoping = $tenantScoping;
        $this->tableSchemaService = $tableSchemaService;
        $this->model = Allocation::class;
        $this->table = $table;
        $this->modelAdapter = $adapter;
        $this->serviceProvider = $serviceProvider;
    }
}