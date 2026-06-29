<?php

namespace Siren\Configs\Service\Datastores\Config;

use Siren\Vendor\PHPNomad\Database\Providers\DatabaseServiceProvider;
use Siren\Vendor\PHPNomad\Database\Services\TableSchemaService;
use Siren\Configs\Core\Datastores\Config\Interfaces\ConfigDatastoreHandler;
use Siren\Configs\Core\Models\Adapters\ConfigAdapter;
use Siren\Configs\Core\Models\Config;
use Siren\Organizations\Core\Interfaces\TenantScopingStrategy;
use Siren\Organizations\Service\Datastores\TenantScopedDatabaseDatastoreHandler;

class ConfigDatabaseDatastoreHandler extends TenantScopedDatabaseDatastoreHandler implements ConfigDatastoreHandler
{
    public function __construct(
        DatabaseServiceProvider $serviceProvider,
        ConfigsTable $table,
        ConfigAdapter $adapter,
        TableSchemaService $tableSchemaService,
        TenantScopingStrategy $tenantScoping
    )
    {
        $this->tenantScoping = $tenantScoping;
        $this->tableSchemaService = $tableSchemaService;
        $this->model = Config::class;
        $this->table = $table;
        $this->modelAdapter = $adapter;
        $this->serviceProvider = $serviceProvider;
    }
}
