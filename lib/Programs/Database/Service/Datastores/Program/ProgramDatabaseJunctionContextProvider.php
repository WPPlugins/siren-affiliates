<?php

namespace Siren\Programs\Database\Service\Datastores\Program;

use Siren\Vendor\PHPNomad\Database\Services\TableSchemaService;
use Siren\Vendor\PHPNomad\Database\Traits\WithDatabaseJunctionContextProvider;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\JunctionContextProvider;
use Siren\Programs\Core\Datastores\Program\Interfaces\ProgramJunctionContextProvider;

class ProgramDatabaseJunctionContextProvider implements ProgramJunctionContextProvider
{
    use WithDatabaseJunctionContextProvider;

    protected ProgramsTable $table;
    protected ProgramDatabaseDatastoreHandler $handler;
    protected TableSchemaService $junctionTableNamingService;

    public function __construct(
        ProgramDatabaseDatastoreHandler $handler,
        ProgramsTable                   $table,
        TableSchemaService              $junctionTableNamingService
    )
    {
        $this->table = $table;
        $this->handler = $handler;
        $this->junctionTableNamingService = $junctionTableNamingService;
    }
}