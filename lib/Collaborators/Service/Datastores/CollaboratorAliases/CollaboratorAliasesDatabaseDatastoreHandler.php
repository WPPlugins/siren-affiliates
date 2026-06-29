<?php

namespace Siren\Collaborators\Service\Datastores\CollaboratorAliases;

use Siren\Vendor\PHPNomad\Database\Providers\DatabaseServiceProvider;
use Siren\Vendor\PHPNomad\Database\Services\TableSchemaService;
use Siren\Collaborators\Core\Datastores\CollaboratorAliases\Interfaces\CollaboratorAliasesDatastoreHandler;
use Siren\Collaborators\Core\Models\Adapters\AliasAdapter;
use Siren\Collaborators\Core\Models\Alias;
use Siren\Organizations\Core\Interfaces\TenantScopingStrategy;
use Siren\Organizations\Service\Datastores\TenantScopedDatabaseDatastoreHandler;

class CollaboratorAliasesDatabaseDatastoreHandler extends TenantScopedDatabaseDatastoreHandler implements CollaboratorAliasesDatastoreHandler
{
    public function __construct(
        DatabaseServiceProvider $serviceProvider,
        CollaboratorAliasesTable $table,
        AliasAdapter $adapter,
        TableSchemaService $tableSchemaService,
        TenantScopingStrategy $tenantScoping
    )
    {
        $this->tenantScoping = $tenantScoping;
        $this->tableSchemaService = $tableSchemaService;
        $this->model = Alias::class;
        $this->table = $table;
        $this->modelAdapter = $adapter;
        $this->serviceProvider = $serviceProvider;
    }
}
