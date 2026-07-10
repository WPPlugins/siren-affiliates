<?php

namespace Siren\Distributions\Core\Datastores\DistributorPostAllocationActions\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasCounts;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasPrimaryKey;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasWhere;
use Siren\Distributions\Core\Models\DistributorPostAllocationAction;

interface DistributorPostAllocationActionDatastore extends Datastore, DatastoreHasWhere, DatastoreHasCounts, DatastoreHasPrimaryKey
{
    /**
     * @return DistributorPostAllocationAction[] Actions bound to the given distributor.
     * @throws DatastoreErrorException
     */
    public function getActionsForDistributor(int $distributorId): array;
}
