<?php

namespace Siren\Mappings\Service\Datastores\Mapping;

use Siren\Organizations\Core\Interfaces\TenantScopingStrategy;
use Siren\Organizations\Service\Datastores\TenantScopedDatabaseDatastoreHandler;
use Siren\Vendor\PHPNomad\Database\Providers\DatabaseServiceProvider;
use Siren\Vendor\PHPNomad\Database\Services\TableSchemaService;
use Siren\Mappings\Core\Datastores\Mapping\Interfaces\MappingDatastoreHandler;
use Siren\Mappings\Core\Models\Adapters\MappingAdapter;
use Siren\Mappings\Core\Models\Mapping;

class MappingDatabaseDatastoreHandler extends TenantScopedDatabaseDatastoreHandler implements MappingDatastoreHandler
{

    public function __construct(
        DatabaseServiceProvider $serviceProvider,
        MappingsTable $table,
        MappingAdapter $adapter,
        TableSchemaService $tableSchemaService,
        TenantScopingStrategy $tenantScoping
    )
    {
        $this->tenantScoping = $tenantScoping;
        $this->tableSchemaService = $tableSchemaService;
        $this->model = Mapping::class;
        $this->table = $table;
        $this->modelAdapter = $adapter;
        $this->serviceProvider = $serviceProvider;
    }
}