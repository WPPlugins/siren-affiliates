<?php

namespace Siren\Conversions\Service\Datastores\Conversion;

use Siren\Organizations\Core\Interfaces\TenantScopingStrategy;
use Siren\Organizations\Service\Datastores\TenantScopedDatabaseDatastoreHandler;
use Siren\Vendor\PHPNomad\Database\Providers\DatabaseServiceProvider;
use Siren\Vendor\PHPNomad\Database\Services\TableSchemaService;
use Siren\Conversions\Core\Datastores\Conversion\Interfaces\ConversionDatastoreHandler;
use Siren\Conversions\Core\Models\Adapters\ConversionAdapter;
use Siren\Conversions\Core\Models\Conversion;

class ConversionDatabaseDatastoreHandler extends TenantScopedDatabaseDatastoreHandler implements ConversionDatastoreHandler
{

    public function __construct(
        DatabaseServiceProvider $serviceProvider,
        ConversionsTable $table,
        ConversionAdapter $adapter,
        TableSchemaService $tableSchemaService,
        TenantScopingStrategy $tenantScoping
    )
    {
        $this->tenantScoping = $tenantScoping;
        $this->tableSchemaService = $tableSchemaService;
        $this->model = Conversion::class;
        $this->table = $table;
        $this->modelAdapter = $adapter;
        $this->serviceProvider = $serviceProvider;
    }
}