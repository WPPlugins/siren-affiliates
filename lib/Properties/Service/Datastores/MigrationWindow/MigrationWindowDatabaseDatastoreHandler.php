<?php

namespace Siren\Properties\Service\Datastores\MigrationWindow;

use Siren\Vendor\PHPNomad\Database\Abstracts\IdentifiableDatabaseDatastoreHandler;
use Siren\Vendor\PHPNomad\Database\Providers\DatabaseServiceProvider;
use Siren\Vendor\PHPNomad\Database\Services\TableSchemaService;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DuplicateEntryException;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Core\Support\DuplicateKeyError;
use Siren\Properties\Core\Datastores\MigrationWindow\Interfaces\MigrationWindowDatastoreHandler;
use Siren\Properties\Core\Models\Adapters\MigrationWindowAdapter;
use Siren\Properties\Core\Models\MigrationWindow;

/**
 * Two approvals of one site at once can both find no window and insert. The
 * database refuses the second through the unique index on organization and
 * Property, which is turned into {@see DuplicateEntryException} here so the
 * service updates the row the other request wrote.
 */
class MigrationWindowDatabaseDatastoreHandler extends IdentifiableDatabaseDatastoreHandler implements MigrationWindowDatastoreHandler
{
    public function __construct(
        DatabaseServiceProvider $serviceProvider,
        MigrationWindowsTable $table,
        MigrationWindowAdapter $adapter,
        TableSchemaService $tableSchemaService
    ) {
        $this->serviceProvider = $serviceProvider;
        $this->table = $table;
        $this->modelAdapter = $adapter;
        $this->tableSchemaService = $tableSchemaService;
        $this->model = MigrationWindow::class;
    }

    /** @inheritDoc */
    public function create(array $attributes): DataModel
    {
        try {
            return parent::create($attributes);
        } catch (DuplicateEntryException $e) {
            throw $e;
        } catch (DatastoreErrorException $e) {
            if (DuplicateKeyError::matches($e)) {
                throw new DuplicateEntryException('A migration window for this site already exists.', 0, $e);
            }

            throw $e;
        }
    }
}
