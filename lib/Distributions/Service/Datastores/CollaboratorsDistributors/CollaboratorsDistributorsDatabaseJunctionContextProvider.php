<?php

namespace Siren\Distributions\Service\Datastores\CollaboratorsDistributors;

use Siren\Vendor\PHPNomad\Database\Services\TableSchemaService;
use Siren\Vendor\PHPNomad\Database\Traits\WithDatabaseJunctionContextProvider;
use Siren\Distributions\Core\Datastores\CollaboratorsDistributors\Interfaces\CollaboratorsDistributorsJunctionContextProvider;

class CollaboratorsDistributorsDatabaseJunctionContextProvider implements CollaboratorsDistributorsJunctionContextProvider
{
    use WithDatabaseJunctionContextProvider;

    protected CollaboratorsDistributorsTable $table;
    protected CollaboratorsDistributorsDatabaseDatastoreHandler $handler;
    protected TableSchemaService $junctionTableNamingService;

    public function __construct(
        CollaboratorsDistributorsDatabaseDatastoreHandler $handler,
        CollaboratorsDistributorsTable                    $table,
        TableSchemaService                                $junctionTableNamingService
    )
    {
        $this->table = $table;
        $this->handler = $handler;
        $this->junctionTableNamingService = $junctionTableNamingService;
    }
}
