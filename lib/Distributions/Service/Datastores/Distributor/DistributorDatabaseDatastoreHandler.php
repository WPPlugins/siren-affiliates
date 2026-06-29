<?php

namespace Siren\Distributions\Service\Datastores\Distributor;

use Siren\Organizations\Core\Interfaces\TenantScopingStrategy;
use Siren\Organizations\Service\Datastores\TenantScopedDatabaseDatastoreHandler;
use Siren\Vendor\PHPNomad\Database\Providers\DatabaseServiceProvider;
use Siren\Vendor\PHPNomad\Database\Services\TableSchemaService;
use Siren\Distributions\Core\Datastores\Distributor\Interfaces\DistributorDatastoreHandler;
use Siren\Distributions\Core\Models\Adapters\DistributorAdapter;
use Siren\Distributions\Core\Models\Distributor;

class DistributorDatabaseDatastoreHandler extends TenantScopedDatabaseDatastoreHandler implements DistributorDatastoreHandler
{

    public function __construct(
        DatabaseServiceProvider $serviceProvider,
        DistributorsTable $table,
        DistributorAdapter $adapter,
        TableSchemaService $tableSchemaService,
        TenantScopingStrategy $tenantScoping
    )
    {
        $this->tenantScoping = $tenantScoping;
        $this->model = Distributor::class;
        $this->table = $table;
        $this->modelAdapter = $adapter;
        $this->serviceProvider = $serviceProvider;
        $this->tableSchemaService = $tableSchemaService;
    }
}
