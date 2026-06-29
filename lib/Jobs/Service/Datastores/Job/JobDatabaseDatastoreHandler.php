<?php

namespace Siren\Jobs\Service\Datastores\Job;

use Siren\Vendor\PHPNomad\Database\Providers\DatabaseServiceProvider;
use Siren\Vendor\PHPNomad\Database\Services\TableSchemaService;
use Siren\Jobs\Core\Datastores\Job\Interfaces\JobDatastore;
use Siren\Jobs\Core\Models\Adapters\JobAdapter;
use Siren\Jobs\Core\Models\Job;
use Siren\Organizations\Core\Interfaces\TenantScopingStrategy;
use Siren\Organizations\Service\Datastores\TenantScopedDatabaseDatastoreHandler;

/**
 * Tenant-scoped database handler for the unified jobs table.
 */
class JobDatabaseDatastoreHandler extends TenantScopedDatabaseDatastoreHandler implements JobDatastore
{
    public function __construct(
        DatabaseServiceProvider $serviceProvider,
        JobsTable               $table,
        JobAdapter              $adapter,
        TableSchemaService      $tableSchemaService,
        TenantScopingStrategy   $tenantScoping
    ) {
        $this->tenantScoping = $tenantScoping;
        $this->tableSchemaService = $tableSchemaService;
        $this->model = Job::class;
        $this->table = $table;
        $this->modelAdapter = $adapter;
        $this->serviceProvider = $serviceProvider;
    }
}
