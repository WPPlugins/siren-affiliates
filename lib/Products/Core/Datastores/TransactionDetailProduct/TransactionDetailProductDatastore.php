<?php

namespace Siren\Products\Core\Datastores\TransactionDetailProduct;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreCountDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastorePrimaryKeyDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreWhereDecorator;
use Siren\Products\Core\Datastores\TransactionDetailProduct\Interfaces\TransactionDetailProductDatastore as TransactionDetailProductDatastoreInterface;
use Siren\Products\Core\Datastores\TransactionDetailProduct\Interfaces\TransactionDetailProductDatastoreHandler;

class TransactionDetailProductDatastore implements TransactionDetailProductDatastoreInterface
{
    use WithDatastoreDecorator;
    use WithDatastoreWhereDecorator;
    use WithDatastoreCountDecorator;
    use WithDatastorePrimaryKeyDecorator;

    protected Datastore $datastoreHandler;

    public function __construct(
        TransactionDetailProductDatastoreHandler $datastoreHandler
    ) {
        $this->datastoreHandler = $datastoreHandler;
    }
}
