<?php

namespace Siren\Properties\Service\Datastores\ConnectedSiteState;

use Siren\Vendor\PHPNomad\Database\Abstracts\IdentifiableDatabaseDatastoreHandler;
use Siren\Vendor\PHPNomad\Database\Providers\DatabaseServiceProvider;
use Siren\Vendor\PHPNomad\Database\Services\TableSchemaService;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DuplicateEntryException;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Core\Support\DuplicateKeyError;
use Siren\Properties\Core\Datastores\ConnectedSiteState\Interfaces\ConnectedSiteStateDatastoreHandler;
use Siren\Properties\Core\Models\Adapters\ConnectedSiteStateAdapter;
use Siren\Properties\Core\Models\ConnectedSiteState;

/**
 * Two first reports for one site can both find no row and insert. The
 * database refuses the second through the unique index on organization and
 * Property, and the driver reports that as a generic failure. It is turned
 * into {@see DuplicateEntryException} here, so the service updates the row
 * the other request wrote.
 */
class ConnectedSiteStateDatabaseDatastoreHandler extends IdentifiableDatabaseDatastoreHandler implements ConnectedSiteStateDatastoreHandler
{
    public function __construct(
        DatabaseServiceProvider $serviceProvider,
        ConnectedSiteStatesTable $table,
        ConnectedSiteStateAdapter $adapter,
        TableSchemaService $tableSchemaService
    ) {
        $this->serviceProvider = $serviceProvider;
        $this->table = $table;
        $this->modelAdapter = $adapter;
        $this->tableSchemaService = $tableSchemaService;
        $this->model = ConnectedSiteState::class;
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
                throw new DuplicateEntryException('A state for this site already exists.', 0, $e);
            }

            throw $e;
        }
    }
}
