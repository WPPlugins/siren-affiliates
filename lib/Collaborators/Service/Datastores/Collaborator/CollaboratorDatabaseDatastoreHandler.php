<?php

namespace Siren\Collaborators\Service\Datastores\Collaborator;

use Siren\Organizations\Core\Interfaces\TenantScopingStrategy;
use Siren\Organizations\Service\Datastores\TenantScopedDatabaseDatastoreHandler;
use Siren\Vendor\PHPNomad\Database\Providers\DatabaseServiceProvider;
use Siren\Vendor\PHPNomad\Database\Services\TableSchemaService;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastoreHandler;
use Siren\Collaborators\Core\Models\Adapters\CollaboratorAdapter;
use Siren\Collaborators\Core\Models\Collaborator;

class CollaboratorDatabaseDatastoreHandler extends TenantScopedDatabaseDatastoreHandler implements CollaboratorDatastoreHandler
{

    public function __construct(
        DatabaseServiceProvider $serviceProvider,
        CollaboratorsTable $table,
        CollaboratorAdapter $adapter,
        TableSchemaService $tableSchemaService,
        TenantScopingStrategy $tenantScoping
    )
    {
        $this->tenantScoping = $tenantScoping;
        $this->tableSchemaService = $tableSchemaService;
        $this->model = Collaborator::class;
        $this->table = $table;
        $this->modelAdapter = $adapter;
        $this->serviceProvider = $serviceProvider;
    }
}