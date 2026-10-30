<?php

namespace Siren\Properties\Core\Datastores\ConnectedStoreProduct;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreCountDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastorePrimaryKeyDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreWhereDecorator;
use Siren\Properties\Core\Datastores\ConnectedStoreProduct\Interfaces\ConnectedStoreProductDatastore as ConnectedStoreProductDatastoreInterface;
use Siren\Properties\Core\Datastores\ConnectedStoreProduct\Interfaces\ConnectedStoreProductDatastoreHandler;

class ConnectedStoreProductDatastore implements ConnectedStoreProductDatastoreInterface
{
    use WithDatastoreDecorator;
    use WithDatastoreWhereDecorator;
    use WithDatastoreCountDecorator;
    use WithDatastorePrimaryKeyDecorator;

    protected Datastore $datastoreHandler;

    public function __construct(ConnectedStoreProductDatastoreHandler $datastoreHandler)
    {
        $this->datastoreHandler = $datastoreHandler;
    }
}
