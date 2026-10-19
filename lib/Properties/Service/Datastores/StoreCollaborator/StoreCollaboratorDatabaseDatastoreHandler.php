<?php

namespace Siren\Properties\Service\Datastores\StoreCollaborator;

use Siren\Vendor\PHPNomad\Database\Providers\DatabaseServiceProvider;
use Siren\Vendor\PHPNomad\Database\Services\TableSchemaService;
use Siren\Organizations\Core\Interfaces\TenantScopingStrategy;
use Siren\Organizations\Service\Datastores\TenantScopedDatabaseDatastoreHandler;
use Siren\Properties\Core\Datastores\StoreCollaborator\Interfaces\StoreCollaboratorDatastoreHandler;
use Siren\Properties\Core\Models\Adapters\StoreCollaboratorAdapter;
use Siren\Properties\Core\Models\StoreCollaborator;

/**
 * Tenant-scoped: associations are always read and written within the current org.
 */
class StoreCollaboratorDatabaseDatastoreHandler extends TenantScopedDatabaseDatastoreHandler implements StoreCollaboratorDatastoreHandler
{
    public function __construct(
        DatabaseServiceProvider   $serviceProvider,
        StoreCollaboratorsTable   $table,
        StoreCollaboratorAdapter  $adapter,
        TableSchemaService        $tableSchemaService,
        TenantScopingStrategy     $tenantScoping
    ) {
        $this->tableSchemaService = $tableSchemaService;
        $this->model = StoreCollaborator::class;
        $this->table = $table;
        $this->modelAdapter = $adapter;
        $this->serviceProvider = $serviceProvider;
        $this->tenantScoping = $tenantScoping;
    }
}
