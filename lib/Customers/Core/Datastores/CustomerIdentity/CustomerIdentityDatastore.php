<?php

namespace Siren\Customers\Core\Datastores\CustomerIdentity;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreCountDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastorePrimaryKeyDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreWhereDecorator;
use Siren\Customers\Core\Datastores\CustomerIdentity\Interfaces\CustomerIdentityDatastore as CustomerIdentityDatastoreInterface;
use Siren\Customers\Core\Datastores\CustomerIdentity\Interfaces\CustomerIdentityDatastoreHandler;

class CustomerIdentityDatastore implements CustomerIdentityDatastoreInterface
{
    use WithDatastoreDecorator;
    use WithDatastoreWhereDecorator;
    use WithDatastoreCountDecorator;
    use WithDatastorePrimaryKeyDecorator;

    protected Datastore $datastoreHandler;

    public function __construct(
        CustomerIdentityDatastoreHandler $datastoreHandler
    ) {
        $this->datastoreHandler = $datastoreHandler;
    }

    /**
     * @inheritDoc
     */
    public function accountFactCountsByStore(array $propertyIds): array
    {
        /** @var CustomerIdentityDatastoreHandler $handler */
        $handler = $this->datastoreHandler;

        return $handler->accountFactCountsByStore($propertyIds);
    }
}
