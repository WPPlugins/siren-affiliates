<?php

namespace Siren\Distributions\Service\Datastores\Distribution;

use Siren\Organizations\Core\Interfaces\TenantScopingStrategy;
use Siren\Organizations\Service\Datastores\TenantScopedDatabaseDatastoreHandler;
use Siren\Vendor\PHPNomad\Database\Providers\DatabaseServiceProvider;
use Siren\Vendor\PHPNomad\Database\Services\TableSchemaService;
use Siren\Distributions\Core\Datastores\Distribution\Interfaces\DistributionDatastoreHandler;
use Siren\Distributions\Core\Models\Adapters\DistributionAdapter;
use Siren\Distributions\Core\Models\Distribution;

class DistributionDatabaseDatastoreHandler extends TenantScopedDatabaseDatastoreHandler implements DistributionDatastoreHandler
{

    public function __construct(
        DatabaseServiceProvider $serviceProvider,
        DistributionsTable $table,
        DistributionAdapter $adapter,
        TableSchemaService $tableSchemaService,
        TenantScopingStrategy $tenantScoping
    )
    {
        $this->tenantScoping = $tenantScoping;
        $this->tableSchemaService = $tableSchemaService;
        $this->model = Distribution::class;
        $this->table = $table;
        $this->modelAdapter = $adapter;
        $this->serviceProvider = $serviceProvider;
    }
}