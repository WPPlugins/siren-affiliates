<?php

namespace Siren\ProgramGroups\Service\Datastores\ProgramsProgramGroups;

use Siren\Organizations\Core\Interfaces\TenantScopingStrategy;
use Siren\Organizations\Service\Datastores\TenantScopedDatabaseDatastoreHandler;
use Siren\Vendor\PHPNomad\Database\Providers\DatabaseServiceProvider;
use Siren\Vendor\PHPNomad\Database\Services\TableSchemaService;
use Siren\ProgramGroups\Core\Datastores\ProgramsProgramGroups\Interfaces\ProgramsProgramGroupsDatastoreHandler as ProgramsProgramGroupsDatastoreHandlerInterface;
use Siren\ProgramGroups\Core\Models\Adapters\ProgramProgramGroupAdapter;
use Siren\ProgramGroups\Core\Models\ProgramProgramGroup;

class ProgramsProgramGroupsDatastoreHandler extends TenantScopedDatabaseDatastoreHandler implements ProgramsProgramGroupsDatastoreHandlerInterface
{

    /**
     * Initializes the datastore handler with dependencies required for program-group association operations.
     *
     * @param DatabaseServiceProvider $serviceProvider Service provider for database connections and query execution.
     * @param ProgramsProgramGroupsTable $table Table definition for the programs-program groups junction table schema.
     * @param ProgramProgramGroupAdapter $adapter Adapter for converting between database records and ProgramProgramGroup models.
     * @param TableSchemaService $tableSchemaService Service for managing table schema operations.
     */
    public function __construct(
        DatabaseServiceProvider       $serviceProvider,
        ProgramsProgramGroupsTable    $table,
        ProgramProgramGroupAdapter    $adapter,
        TableSchemaService            $tableSchemaService,
        TenantScopingStrategy $tenantScoping
    )
    {
        $this->tenantScoping = $tenantScoping;
        $this->model = ProgramProgramGroup::class;
        $this->table = $table;
        $this->modelAdapter = $adapter;
        $this->serviceProvider = $serviceProvider;
        $this->tableSchemaService = $tableSchemaService;
    }
}
