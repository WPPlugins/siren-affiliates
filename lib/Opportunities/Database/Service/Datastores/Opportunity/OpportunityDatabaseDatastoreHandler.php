<?php

namespace Siren\Opportunities\Database\Service\Datastores\Opportunity;

use Siren\Organizations\Core\Interfaces\TenantScopingStrategy;
use Siren\Organizations\Service\Datastores\TenantScopedDatabaseDatastoreHandler;
use Siren\Vendor\PHPNomad\Database\Providers\DatabaseServiceProvider;
use Siren\Vendor\PHPNomad\Database\Services\TableSchemaService;
use Siren\Opportunities\Core\Datastores\Opportunity\Interfaces\OpportunityDatastoreHandler;
use Siren\Opportunities\Core\Models\Adapters\OpportunityAdapter;
use Siren\Opportunities\Core\Models\Opportunity;

class OpportunityDatabaseDatastoreHandler extends TenantScopedDatabaseDatastoreHandler implements OpportunityDatastoreHandler
{

    public function __construct(
        DatabaseServiceProvider $serviceProvider,
        OpportunitiesTable $table,
        OpportunityAdapter $adapter,
        TableSchemaService $tableSchemaService,
        TenantScopingStrategy $tenantScoping
    )
    {
        $this->tenantScoping = $tenantScoping;
        $this->tableSchemaService = $tableSchemaService;
        $this->model = Opportunity::class;
        $this->table = $table;
        $this->modelAdapter = $adapter;
        $this->serviceProvider = $serviceProvider;
    }
}