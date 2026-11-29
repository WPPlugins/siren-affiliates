<?php

namespace Siren\Customers\Database\Service\Datastores\CustomerCollaborator;

use Siren\Vendor\PHPNomad\Database\Providers\DatabaseServiceProvider;
use Siren\Vendor\PHPNomad\Database\Services\TableSchemaService;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DuplicateEntryException;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Core\Support\DuplicateKeyError;
use Siren\Customers\Core\Datastores\CustomerCollaborator\Interfaces\CustomerCollaboratorDatastoreHandler;
use Siren\Customers\Core\Models\Adapters\CustomerCollaboratorAdapter;
use Siren\Customers\Core\Models\CustomerCollaborator;
use Siren\Organizations\Core\Interfaces\TenantScopingStrategy;
use Siren\Organizations\Service\Datastores\TenantScopedDatabaseDatastoreHandler;

/**
 * Two requests can write the same row at once. The database refuses the
 * second through the linkKey, which this reports as {@see DuplicateEntryException}.
 */
class CustomerCollaboratorDatabaseDatastoreHandler extends TenantScopedDatabaseDatastoreHandler implements CustomerCollaboratorDatastoreHandler
{
    public function __construct(
        DatabaseServiceProvider $serviceProvider,
        CustomerCollaboratorsTable $table,
        CustomerCollaboratorAdapter $adapter,
        TableSchemaService $tableSchemaService,
        TenantScopingStrategy $tenantScoping
    ) {
        $this->tenantScoping = $tenantScoping;
        $this->tableSchemaService = $tableSchemaService;
        $this->model = CustomerCollaborator::class;
        $this->table = $table;
        $this->modelAdapter = $adapter;
        $this->serviceProvider = $serviceProvider;
    }

    /** @inheritDoc */
    public function create(array $attributes): DataModel
    {
        try {
            return parent::create($attributes);
        } catch (DuplicateEntryException $e) {
            throw $e;
        } catch (DatastoreErrorException $e) {
            if (DuplicateKeyError::matches($e, CustomerCollaboratorsTable::LINK_KEY_INDEX)) {
                throw new DuplicateEntryException('This customer is already linked to this collaborator.', 0, $e); /* phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the message is escaped. The rest is a previous exception, a code or context data, never echoed as HTML. */
            }

            throw $e;
        }
    }
}
