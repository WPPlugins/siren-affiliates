<?php

namespace Siren\Obligations\Database\Service\Datastores\Obligation;

use Siren\Organizations\Core\Interfaces\TenantScopingStrategy;
use Siren\Organizations\Service\Datastores\TenantScopedDatabaseDatastoreHandler;
use Siren\Vendor\PHPNomad\Database\Providers\DatabaseServiceProvider;
use Siren\Vendor\PHPNomad\Database\Services\TableSchemaService;
use Siren\Obligations\Core\Datastores\Obligation\Interfaces\ObligationDatastoreHandler;
use Siren\Obligations\Core\Models\Adapters\ObligationAdapter;
use Siren\Obligations\Core\Models\Obligation;

class ObligationDatabaseDatastoreHandler extends TenantScopedDatabaseDatastoreHandler implements ObligationDatastoreHandler
{

    public function __construct(
        DatabaseServiceProvider $serviceProvider,
        ObligationsTable $table,
        ObligationAdapter $adapter,
        TableSchemaService $tableSchemaService,
        TenantScopingStrategy $tenantScoping
    )
    {
        $this->tenantScoping = $tenantScoping;
        $this->tableSchemaService = $tableSchemaService;
        $this->model = Obligation::class;
        $this->table = $table;
        $this->modelAdapter = $adapter;
        $this->serviceProvider = $serviceProvider;
    }
}