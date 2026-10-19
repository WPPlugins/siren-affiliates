<?php

namespace Siren\Collaborators\Database\Service\Datastores\Collaborator;

use Siren\Vendor\PHPNomad\Database\Services\TableSchemaService;
use Siren\Vendor\PHPNomad\Database\Traits\WithDatabaseJunctionContextProvider;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorJunctionContextProvider;

class CollaboratorDatabaseJunctionContextProvider implements CollaboratorJunctionContextProvider
{
    use WithDatabaseJunctionContextProvider;

    protected CollaboratorsTable $table;
    protected CollaboratorDatabaseDatastoreHandler $handler;
    protected TableSchemaService $junctionTableNamingService;

    public function __construct(
        CollaboratorDatabaseDatastoreHandler $handler,
        CollaboratorsTable                   $table,
        TableSchemaService                   $junctionTableNamingService
    )
    {
        $this->table = $table;
        $this->handler = $handler;
        $this->junctionTableNamingService = $junctionTableNamingService;
    }
}