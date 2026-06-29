<?php

namespace Siren\Distributions\Core\Facades;

use Siren\Vendor\PHPNomad\Database\Traits\WithModelAdapterFacadeMethods;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreFacadeMethods;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastorePrimaryKeyFacadeMethods;
use Siren\Vendor\PHPNomad\Facade\Abstracts\Facade;
use Siren\Vendor\PHPNomad\Singleton\Traits\WithInstance;
use Siren\Distributions\Core\Datastores\DistributorMetricTypes\Interfaces\DistributorMetricTypeDatastore;
use Siren\Distributions\Core\Models\Adapters\DistributorMetricTypeAdapter;
use Siren\Distributions\Core\Models\DistributorMetricType;

/**
 * Facade for DistributorMetricTypeDatastore.
 *
 * Provides a public static interface to the DistributorMetricType datastore for managing
 * metric type configurations per distributor (defines which metrics are tracked and
 * how they're weighted for each distributor).
 *
 * @method static DistributorMetricTypeDatastore getContainedInstance() Gets the underlying datastore instance
 * @method static void update(array $args) Updates a distributor metric type record
 * @method static void create(array $args) Creates a new distributor metric type record
 * @method static array getDataFromModel(DistributorMetricType $model) Converts model to array
 * @method static DistributorMetricType buildModelFromArray(array $data) Builds model from array
 * @method static DistributorMetricType getById(int $id) Gets distributor metric type by ID
 * @method static int countAndWhere(array $args) Counts records matching criteria
 * @method static DistributorMetricType[] andWhere(array $args) Queries records matching criteria
 *
 * @package Siren\Distributions\Core\Facades
 */
class DistributorMetricTypes extends Facade
{
    use WithDatastoreFacadeMethods;
    use WithDatastorePrimaryKeyFacadeMethods;
    use WithModelAdapterFacadeMethods;
    use WithInstance;

    /**
     * Gets the metric type configuration for a specific distributor and metric type.
     *
     * @param int $distributorId
     * @param string $metricType
     * @return DistributorMetricType
     * @throws RecordNotFoundException
     * @throws DatastoreErrorException
     */
    public static function getMetricTypeForDistributor(int $distributorId, string $metricType): DistributorMetricType
    {
        return static::instance()->getContainedInstance()->getMetricTypeForDistributor($distributorId, $metricType);
    }

    /**
     * Gets all metric types configured for a distributor.
     *
     * @param int $distributorId
     * @return DistributorMetricType[]
     * @throws DatastoreErrorException
     */
    public static function getDistributorMetricTypes(int $distributorId): array
    {
        return static::instance()->getContainedInstance()->getDistributorMetricTypes($distributorId);
    }

    /** @inheritDoc */
    protected function getModelAdapterInstance(): string
    {
        return DistributorMetricTypeAdapter::class;
    }

    /** @inheritDoc */
    protected function abstractInstance(): string
    {
        return DistributorMetricTypeDatastore::class;
    }
}
