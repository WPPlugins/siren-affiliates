<?php

namespace Siren\Collaborators\Database\Service\Datastores\CollaboratorsPrograms;

use Siren\Vendor\PHPNomad\Database\Services\TableSchemaService;
use Siren\Vendor\PHPNomad\Database\Traits\WithDatabaseJunctionContextProvider;
use Siren\Collaborators\Core\Datastores\CollaboratorsPrograms\Interfaces\CollaboratorsProgramsJunctionContextProvider;
class CollaboratorsProgramsDatabaseJunctionContextProvider implements CollaboratorsProgramsJunctionContextProvider
{
    use WithDatabaseJunctionContextProvider;

    protected CollaboratorsProgramsTable $table;
    protected CollaboratorsProgramsDatabaseDatastoreHandler $handler;
    protected TableSchemaService $junctionTableNamingService;

    public function __construct(
        CollaboratorsProgramsDatabaseDatastoreHandler $handler,
        CollaboratorsProgramsTable             $table,
        TableSchemaService                   $junctionTableNamingService
    ){
        $this->table = $table;
        $this->handler = $handler;
        $this->junctionTableNamingService = $junctionTableNamingService;
    }
}