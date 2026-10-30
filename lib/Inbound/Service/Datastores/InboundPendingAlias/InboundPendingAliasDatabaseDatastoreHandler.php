<?php

namespace Siren\Inbound\Service\Datastores\InboundPendingAlias;

use Siren\Vendor\PHPNomad\Database\Providers\DatabaseServiceProvider;
use Siren\Vendor\PHPNomad\Database\Services\TableSchemaService;
use Siren\Inbound\Core\Datastores\InboundPendingAlias\Interfaces\InboundPendingAliasDatastore;
use Siren\Inbound\Core\Models\Adapters\InboundPendingAliasAdapter;
use Siren\Inbound\Core\Models\InboundPendingAlias;
use Siren\Organizations\Core\Interfaces\TenantScopingStrategy;
use Siren\Organizations\Service\Datastores\TenantScopedDatabaseDatastoreHandler;

/**
 * Tenant-scoped database storage for pending order aliases.
 */
class InboundPendingAliasDatabaseDatastoreHandler extends TenantScopedDatabaseDatastoreHandler implements InboundPendingAliasDatastore
{
    public function __construct(
        DatabaseServiceProvider    $serviceProvider,
        InboundPendingAliasesTable $table,
        InboundPendingAliasAdapter $adapter,
        TableSchemaService         $tableSchemaService,
        TenantScopingStrategy      $tenantScoping
    ) {
        $this->tenantScoping = $tenantScoping;
        $this->tableSchemaService = $tableSchemaService;
        $this->model = InboundPendingAlias::class;
        $this->table = $table;
        $this->modelAdapter = $adapter;
        $this->serviceProvider = $serviceProvider;
    }
}
