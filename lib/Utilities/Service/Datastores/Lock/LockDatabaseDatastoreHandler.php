<?php

namespace Siren\Utilities\Service\Datastores\Lock;

use Siren\Vendor\PHPNomad\Database\Providers\DatabaseServiceProvider;
use Siren\Vendor\PHPNomad\Database\Services\TableSchemaService;
use Siren\Utilities\Core\Datastores\Lock\Interfaces\LockDatastoreHandler;
use Siren\Utilities\Core\Models\Adapters\LockAdapter;
use Siren\Utilities\Core\Models\Lock;
use Siren\Organizations\Core\Interfaces\TenantScopingStrategy;
use Siren\Organizations\Service\Datastores\TenantScopedDatabaseDatastoreHandler;

class LockDatabaseDatastoreHandler extends TenantScopedDatabaseDatastoreHandler implements LockDatastoreHandler
{
    public function __construct(
        DatabaseServiceProvider $serviceProvider,
        LocksTable $table,
        LockAdapter $adapter,
        TableSchemaService $tableSchemaService,
        TenantScopingStrategy $tenantScoping
    ) {
        $this->tenantScoping = $tenantScoping;
        $this->tableSchemaService = $tableSchemaService;
        $this->model = Lock::class;
        /** @phpstan-ignore assign.propertyType (LocksTable implements Interfaces\Table; framework property-covariance false-positive, the same one CreditEntriesTable carries) */
        $this->table = $table;
        $this->modelAdapter = $adapter;
        $this->serviceProvider = $serviceProvider;
    }
}
