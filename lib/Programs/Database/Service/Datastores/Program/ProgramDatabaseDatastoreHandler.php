<?php

namespace Siren\Programs\Database\Service\Datastores\Program;

use Siren\Organizations\Core\Interfaces\TenantScopingStrategy;
use Siren\Organizations\Service\Datastores\TenantScopedDatabaseDatastoreHandler;
use Siren\Vendor\PHPNomad\Database\Providers\DatabaseServiceProvider;
use Siren\Vendor\PHPNomad\Database\Services\TableSchemaService;
use Siren\Programs\Core\Datastores\Program\Interfaces\ProgramDatastoreHandler;
use Siren\Programs\Core\Models\Adapters\ProgramAdapter;
use Siren\Programs\Core\Models\Program;

class ProgramDatabaseDatastoreHandler extends TenantScopedDatabaseDatastoreHandler implements ProgramDatastoreHandler
{

    public function __construct(
        DatabaseServiceProvider $serviceProvider,
        ProgramsTable $table,
        ProgramAdapter $adapter,
        TableSchemaService $tableSchemaService,
        TenantScopingStrategy $tenantScoping
    )
    {
        $this->tenantScoping = $tenantScoping;
        $this->model = Program::class;
        $this->table = $table;
        $this->modelAdapter = $adapter;
        $this->serviceProvider = $serviceProvider;
        $this->tableSchemaService = $tableSchemaService;
    }
}