<?php
namespace Siren\Distributions\Core\Datastores\Allocation;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreCountDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreWhereDecorator;
use Siren\Distributions\Core\Datastores\Allocation\Interfaces\AllocationDatastore as AllocationDatastoreInterface;
use Siren\Distributions\Core\Datastores\Allocation\Interfaces\AllocationDatastoreHandler;

class AllocationDatastore implements AllocationDatastoreInterface
{
    use WithDatastoreDecorator;
    use WithDatastoreWhereDecorator;
    use WithDatastoreCountDecorator;

    protected Datastore $datastoreHandler;

    public function __construct(
        AllocationDatastoreHandler $datastoreHandler
    )
    {
        $this->datastoreHandler = $datastoreHandler;
    }
}