<?php

namespace Siren\ProgramGroups\Service\Datastores\ProgramGroup;

use Siren\Organizations\Core\Interfaces\TenantScopingStrategy;
use Siren\Organizations\Service\Datastores\TenantScopedDatabaseDatastoreHandler;
use Siren\Vendor\PHPNomad\Database\Providers\DatabaseServiceProvider;
use Siren\Vendor\PHPNomad\Database\Services\TableSchemaService;
use Siren\ProgramGroups\Core\Datastores\ProgramGroup\Interfaces\ProgramGroupDatastoreHandler as ProgramGroupDatastoreHandlerInterface;
use Siren\ProgramGroups\Core\Models\Adapters\ProgramGroupAdapter;
use Siren\ProgramGroups\Core\Models\ProgramGroup;

class ProgramGroupDatastoreHandler extends TenantScopedDatabaseDatastoreHandler implements ProgramGroupDatastoreHandlerInterface
{

    /**
     * Initializes the datastore handler with dependencies required for program group database operations.
     *
     * @param DatabaseServiceProvider $serviceProvider Service provider for database connections and query execution.
     * @param ProgramGroupsTable $table Table definition for the program groups schema.
     * @param ProgramGroupAdapter $adapter Adapter for converting between database records and ProgramGroup models.
     * @param TableSchemaService $tableSchemaService Service for managing table schema operations.
     */
    public function __construct(
        DatabaseServiceProvider      $serviceProvider,
        ProgramGroupsTable  $table,
        ProgramGroupAdapter $adapter,
        TableSchemaService           $tableSchemaService,
        TenantScopingStrategy $tenantScoping
    )
    {
        $this->tenantScoping = $tenantScoping;
        $this->model = ProgramGroup::class;
        $this->table = $table;
        $this->modelAdapter = $adapter;
        $this->serviceProvider = $serviceProvider;
        $this->tableSchemaService = $tableSchemaService;
    }
}
