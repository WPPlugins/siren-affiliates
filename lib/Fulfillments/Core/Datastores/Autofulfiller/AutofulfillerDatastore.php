<?php
namespace Siren\Fulfillments\Core\Datastores\Autofulfiller;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreCountDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastorePrimaryKeyDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreWhereDecorator;
use Siren\Fulfillments\Core\Datastores\Autofulfiller\Interfaces\AutofulfillerDatastore as AutofulfillerDatastoreInterface;
use Siren\Fulfillments\Core\Datastores\Autofulfiller\Interfaces\AutofulfillerDatastoreHandler;

class AutofulfillerDatastore implements AutofulfillerDatastoreInterface
{
    use WithDatastoreDecorator;
    use WithDatastoreWhereDecorator;
    use WithDatastoreCountDecorator;
    use WithDatastorePrimaryKeyDecorator;

    protected Datastore $datastoreHandler;

    public function __construct(
        AutofulfillerDatastoreHandler $datastoreHandler
    )
    {
        $this->datastoreHandler = $datastoreHandler;
    }
}