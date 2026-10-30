<?php

namespace Siren\Obligations\Database\Service\Datastores\ObligationSupersession;

use Siren\Vendor\PHPNomad\Database\Providers\DatabaseServiceProvider;
use Siren\Vendor\PHPNomad\Database\Services\TableSchemaService;
use Siren\Obligations\Core\Datastores\ObligationSupersession\Interfaces\ObligationSupersessionDatastoreHandler;
use Siren\Obligations\Core\Models\Adapters\ObligationSupersessionAdapter;
use Siren\Obligations\Core\Models\ObligationSupersession;
use Siren\Organizations\Core\Interfaces\TenantScopingStrategy;
use Siren\Organizations\Service\Datastores\TenantScopedDatabaseDatastoreHandler;

/**
 * Tenant-scoped database storage for obligation supersessions.
 */
class ObligationSupersessionDatabaseDatastoreHandler extends TenantScopedDatabaseDatastoreHandler implements ObligationSupersessionDatastoreHandler
{
    public function __construct(
        DatabaseServiceProvider        $serviceProvider,
        ObligationSupersessionsTable   $table,
        ObligationSupersessionAdapter  $adapter,
        TableSchemaService             $tableSchemaService,
        TenantScopingStrategy          $tenantScoping
    ) {
        $this->tenantScoping = $tenantScoping;
        $this->tableSchemaService = $tableSchemaService;
        $this->model = ObligationSupersession::class;
        $this->table = $table;
        $this->modelAdapter = $adapter;
        $this->serviceProvider = $serviceProvider;
    }
}
