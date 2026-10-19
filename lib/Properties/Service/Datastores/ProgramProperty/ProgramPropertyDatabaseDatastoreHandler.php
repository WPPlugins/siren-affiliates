<?php

namespace Siren\Properties\Service\Datastores\ProgramProperty;

use Siren\Vendor\PHPNomad\Database\Providers\DatabaseServiceProvider;
use Siren\Vendor\PHPNomad\Database\Services\TableSchemaService;
use Siren\Organizations\Core\Interfaces\TenantScopingStrategy;
use Siren\Organizations\Service\Datastores\TenantScopedDatabaseDatastoreHandler;
use Siren\Properties\Core\Datastores\ProgramProperty\Interfaces\ProgramPropertyDatastoreHandler;
use Siren\Properties\Core\Models\Adapters\ProgramPropertyAdapter;
use Siren\Properties\Core\Models\ProgramProperty;

/**
 * Tenant-scoped: eligibility rows are always read/written within the current org.
 */
class ProgramPropertyDatabaseDatastoreHandler extends TenantScopedDatabaseDatastoreHandler implements ProgramPropertyDatastoreHandler
{
    public function __construct(
        DatabaseServiceProvider   $serviceProvider,
        ProgramPropertiesTable    $table,
        ProgramPropertyAdapter    $adapter,
        TableSchemaService        $tableSchemaService,
        TenantScopingStrategy     $tenantScoping
    ) {
        $this->tableSchemaService = $tableSchemaService;
        $this->model = ProgramProperty::class;
        $this->table = $table;
        $this->modelAdapter = $adapter;
        $this->serviceProvider = $serviceProvider;
        $this->tenantScoping = $tenantScoping;
    }
}
