<?php

namespace Siren\Distributions\Core\Datastores\DistributorPostAllocationActions;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreCountDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastorePrimaryKeyDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreWhereDecorator;
use Siren\Distributions\Core\Datastores\DistributorPostAllocationActions\Interfaces\DistributorPostAllocationActionDatastore as BaseDistributorPostAllocationActionDatastore;
use Siren\Distributions\Core\Datastores\DistributorPostAllocationActions\Interfaces\DistributorPostAllocationActionDatastoreHandler;

class DistributorPostAllocationActionDatastore implements BaseDistributorPostAllocationActionDatastore
{
    use WithDatastoreDecorator;
    use WithDatastoreWhereDecorator;
    use WithDatastoreCountDecorator;
    use WithDatastorePrimaryKeyDecorator;

    /**
     * @var DistributorPostAllocationActionDatastoreHandler
     */
    protected Datastore $datastoreHandler;

    public function __construct(DistributorPostAllocationActionDatastoreHandler $datastoreHandler)
    {
        $this->datastoreHandler = $datastoreHandler;
    }

    public function getActionsForDistributor(int $distributorId): array
    {
        return $this->datastoreHandler->getActionsForDistributor($distributorId);
    }
}
