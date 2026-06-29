<?php

namespace Siren\Distributions\Core\Datastores\Distribution\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasCounts;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasPrimaryKey;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasWhere;
use Siren\Distributions\Core\Models\Distribution;

interface DistributionDatastore extends Datastore, DatastoreHasWhere, DatastoreHasCounts, DatastoreHasPrimaryKey
{
    /**
     * @param int $distributorId
     * @return Distribution
     * @throws DatastoreErrorException
     * @throws RecordNotFoundException
     */
    public function getCurrentDistribution(int $distributorId): Distribution;

    /**
     * @return Distribution[]
     * @throws DatastoreErrorException
     */
    public function getReadyDistributions(): array;
}