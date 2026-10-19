<?php

namespace Siren\Properties\Service\Datastores\Property;

use Siren\Vendor\PHPNomad\Database\Providers\DatabaseServiceProvider;
use Siren\Vendor\PHPNomad\Database\Services\TableSchemaService;
use Siren\Organizations\Core\Interfaces\TenantScopingStrategy;
use Siren\Organizations\Service\Datastores\TenantScopedDatabaseDatastoreHandler;
use Siren\Properties\Core\Datastores\Property\Interfaces\PropertyDatastoreHandler;
use Siren\Properties\Core\Models\Adapters\PropertyAdapter;
use Siren\Properties\Core\Models\Property;

class PropertyDatabaseDatastoreHandler extends TenantScopedDatabaseDatastoreHandler implements PropertyDatastoreHandler
{
    public function __construct(
        DatabaseServiceProvider $serviceProvider,
        PropertiesTable         $table,
        PropertyAdapter         $adapter,
        TableSchemaService      $tableSchemaService,
        TenantScopingStrategy   $tenantScoping
    ) {
        $this->tenantScoping = $tenantScoping;
        $this->tableSchemaService = $tableSchemaService;
        $this->model = Property::class;
        $this->table = $table;
        $this->modelAdapter = $adapter;
        $this->serviceProvider = $serviceProvider;
    }
}
