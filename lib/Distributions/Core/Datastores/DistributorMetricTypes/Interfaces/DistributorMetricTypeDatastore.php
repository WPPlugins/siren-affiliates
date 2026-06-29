<?php
namespace Siren\Distributions\Core\Datastores\DistributorMetricTypes\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasCounts;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasPrimaryKey;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasWhere;
use Siren\Distributions\Core\Models\DistributorMetricType;

interface DistributorMetricTypeDatastore extends Datastore, DatastoreHasWhere, DatastoreHasCounts, DatastoreHasPrimaryKey
{
    /**
     * @param int $distributorId
     * @param string $metricType
     * @return DistributorMetricType
     * @throws RecordNotFoundException
     * @throws DatastoreErrorException
     */
    public function getMetricTypeForDistributor(int $distributorId, string $metricType): DistributorMetricType;

    /**
     * @param int $distributorId
     * @return DistributorMetricType[]
     * @throws DatastoreErrorException
     */
    public function getDistributorMetricTypes(int $distributorId): array;
}
