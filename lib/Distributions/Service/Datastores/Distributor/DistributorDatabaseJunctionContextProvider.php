<?php

namespace Siren\Distributions\Service\Datastores\Distributor;

use Siren\Vendor\PHPNomad\Database\Services\TableSchemaService;
use Siren\Vendor\PHPNomad\Database\Traits\WithDatabaseJunctionContextProvider;
use Siren\Distributions\Core\Datastores\Distributor\Interfaces\DistributorJunctionContextProvider;

class DistributorDatabaseJunctionContextProvider implements DistributorJunctionContextProvider
{
    use WithDatabaseJunctionContextProvider;

    protected DistributorsTable $table;
    protected DistributorDatabaseDatastoreHandler $handler;
    protected TableSchemaService $junctionTableNamingService;

    public function __construct(
        DistributorDatabaseDatastoreHandler $handler,
        DistributorsTable                   $table,
        TableSchemaService              $junctionTableNamingService
    )
    {
        $this->table = $table;
        $this->handler = $handler;
        $this->junctionTableNamingService = $junctionTableNamingService;
    }
}
