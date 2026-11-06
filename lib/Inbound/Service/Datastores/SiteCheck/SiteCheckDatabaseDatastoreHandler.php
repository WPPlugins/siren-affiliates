<?php

namespace Siren\Inbound\Service\Datastores\SiteCheck;

use Siren\Vendor\PHPNomad\Database\Providers\DatabaseServiceProvider;
use Siren\Vendor\PHPNomad\Database\Services\TableSchemaService;
use Siren\Inbound\Core\Datastores\SiteCheck\Interfaces\SiteCheckDatastore;
use Siren\Inbound\Core\Models\Adapters\SiteCheckAdapter;
use Siren\Inbound\Core\Models\SiteCheck;
use Siren\Organizations\Core\Interfaces\TenantScopingStrategy;
use Siren\Organizations\Service\Datastores\TenantScopedDatabaseDatastoreHandler;

/**
 * Tenant-scoped database storage for site checks.
 */
class SiteCheckDatabaseDatastoreHandler extends TenantScopedDatabaseDatastoreHandler implements SiteCheckDatastore
{
    public function __construct(
        DatabaseServiceProvider $serviceProvider,
        SiteChecksTable         $table,
        SiteCheckAdapter        $adapter,
        TableSchemaService      $tableSchemaService,
        TenantScopingStrategy   $tenantScoping
    ) {
        $this->tenantScoping = $tenantScoping;
        $this->tableSchemaService = $tableSchemaService;
        $this->model = SiteCheck::class;
        $this->table = $table;
        $this->modelAdapter = $adapter;
        $this->serviceProvider = $serviceProvider;
    }
}
