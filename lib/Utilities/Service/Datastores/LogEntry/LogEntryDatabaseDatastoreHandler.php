<?php

namespace Siren\Utilities\Service\Datastores\LogEntry;

use Siren\Vendor\PHPNomad\Database\Providers\DatabaseServiceProvider;
use Siren\Vendor\PHPNomad\Database\Services\TableSchemaService;
use Siren\Utilities\Core\Datastores\LogEntry\Interfaces\LogEntryDatastore;
use Siren\Utilities\Core\Models\Adapters\LogEntryAdapter;
use Siren\Utilities\Core\Models\LogEntry;
use Siren\Organizations\Core\Interfaces\TenantScopingStrategy;
use Siren\Organizations\Service\Datastores\TenantScopedDatabaseDatastoreHandler;

/**
 * @see \Siren\Utilities\Core\Datastores\LogEntry\Interfaces\LogEntryDatastore
 */
class LogEntryDatabaseDatastoreHandler extends TenantScopedDatabaseDatastoreHandler implements LogEntryDatastore
{
    public function __construct(
        DatabaseServiceProvider $serviceProvider,
        LogEntriesTable    $table,
        LogEntryAdapter    $adapter,
        TableSchemaService      $tableSchemaService,
        TenantScopingStrategy   $tenantScoping
    ) {
        $this->tenantScoping = $tenantScoping;
        $this->tableSchemaService = $tableSchemaService;
        $this->model = LogEntry::class;
        $this->table = $table;
        $this->modelAdapter = $adapter;
        $this->serviceProvider = $serviceProvider;
    }
}
