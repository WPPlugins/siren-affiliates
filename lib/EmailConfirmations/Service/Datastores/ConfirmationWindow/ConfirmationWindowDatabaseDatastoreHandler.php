<?php

namespace Siren\EmailConfirmations\Service\Datastores\ConfirmationWindow;

use Siren\Vendor\PHPNomad\Database\Abstracts\IdentifiableDatabaseDatastoreHandler;
use Siren\Vendor\PHPNomad\Database\Providers\DatabaseServiceProvider;
use Siren\Vendor\PHPNomad\Database\Services\TableSchemaService;
use Siren\EmailConfirmations\Core\Datastores\ConfirmationWindow\Interfaces\ConfirmationWindowDatastoreHandler;
use Siren\EmailConfirmations\Core\Models\Adapters\ConfirmationWindowAdapter;
use Siren\EmailConfirmations\Core\Models\ConfirmationWindow;

/**
 * Database handler for confirmation windows (not tenant-scoped, read during
 * sign-in before a session names an org).
 */
class ConfirmationWindowDatabaseDatastoreHandler extends IdentifiableDatabaseDatastoreHandler implements ConfirmationWindowDatastoreHandler
{
    public function __construct(
        DatabaseServiceProvider   $serviceProvider,
        ConfirmationWindowsTable  $table,
        ConfirmationWindowAdapter $adapter,
        TableSchemaService        $tableSchemaService
    ) {
        $this->tableSchemaService = $tableSchemaService;
        $this->model = ConfirmationWindow::class;
        $this->table = $table;
        $this->modelAdapter = $adapter;
        $this->serviceProvider = $serviceProvider;
    }
}
