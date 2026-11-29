<?php

namespace Siren\Customers\Database\Service\Datastores\CustomerOpportunity;

use Siren\Vendor\PHPNomad\Database\Providers\DatabaseServiceProvider;
use Siren\Vendor\PHPNomad\Database\Services\TableSchemaService;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DuplicateEntryException;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Core\Support\DuplicateKeyError;
use Siren\Customers\Core\Datastores\CustomerOpportunity\Interfaces\CustomerOpportunityDatastoreHandler;
use Siren\Customers\Core\Models\Adapters\CustomerOpportunityAdapter;
use Siren\Customers\Core\Models\CustomerOpportunity;
use Siren\Organizations\Core\Interfaces\TenantScopingStrategy;
use Siren\Organizations\Service\Datastores\TenantScopedDatabaseDatastoreHandler;

/**
 * Two requests can write the same row at once. The database refuses the
 * second through the opportunityKey, which this reports as {@see DuplicateEntryException}.
 */
class CustomerOpportunityDatabaseDatastoreHandler extends TenantScopedDatabaseDatastoreHandler implements CustomerOpportunityDatastoreHandler
{
    public function __construct(
        DatabaseServiceProvider $serviceProvider,
        CustomerOpportunitiesTable $table,
        CustomerOpportunityAdapter $adapter,
        TableSchemaService $tableSchemaService,
        TenantScopingStrategy $tenantScoping
    ) {
        $this->tenantScoping = $tenantScoping;
        $this->tableSchemaService = $tableSchemaService;
        $this->model = CustomerOpportunity::class;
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
            if (DuplicateKeyError::matches($e, CustomerOpportunitiesTable::OPPORTUNITY_KEY_INDEX)) {
                throw new DuplicateEntryException('This opportunity already belongs to a customer.', 0, $e); /* phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the message is escaped. The rest is a previous exception, a code or context data, never echoed as HTML. */
            }

            throw $e;
        }
    }
}
