<?php

namespace Siren\Properties\Service\Datastores\CustomCurrencyProperty;

use Siren\Vendor\PHPNomad\Database\Providers\DatabaseServiceProvider;
use Siren\Vendor\PHPNomad\Database\Services\TableSchemaService;
use Siren\Organizations\Core\Interfaces\TenantScopingStrategy;
use Siren\Organizations\Service\Datastores\TenantScopedDatabaseDatastoreHandler;
use Siren\Properties\Core\Datastores\CustomCurrencyProperty\Interfaces\CustomCurrencyPropertyDatastoreHandler;
use Siren\Properties\Core\Models\Adapters\CustomCurrencyPropertyAdapter;
use Siren\Properties\Core\Models\CustomCurrencyProperty;

/**
 * Tenant-scoped: bindings are always read and written within the current org.
 */
class CustomCurrencyPropertyDatabaseDatastoreHandler extends TenantScopedDatabaseDatastoreHandler implements CustomCurrencyPropertyDatastoreHandler
{
    public function __construct(
        DatabaseServiceProvider        $serviceProvider,
        CustomCurrencyPropertiesTable  $table,
        CustomCurrencyPropertyAdapter  $adapter,
        TableSchemaService             $tableSchemaService,
        TenantScopingStrategy          $tenantScoping
    ) {
        $this->tableSchemaService = $tableSchemaService;
        $this->model = CustomCurrencyProperty::class;
        $this->table = $table;
        $this->modelAdapter = $adapter;
        $this->serviceProvider = $serviceProvider;
        $this->tenantScoping = $tenantScoping;
    }
}
