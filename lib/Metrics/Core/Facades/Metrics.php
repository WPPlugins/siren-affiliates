<?php

namespace Siren\Metrics\Core\Facades;

use Siren\Vendor\PHPNomad\Database\Traits\WithModelAdapterFacadeMethods;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreFacadeMethods;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastorePrimaryKeyFacadeMethods;
use Siren\Vendor\PHPNomad\Facade\Abstracts\Facade;
use Siren\Vendor\PHPNomad\Singleton\Traits\WithInstance;
use Siren\Metrics\Core\Datastores\Metric\Interfaces\MetricDatastore;
use Siren\Metrics\Core\Models\Adapters\MetricAdapter;
use Siren\Metrics\Core\Models\Metric;

/**
 * Facade for MetricDatastore.
 *
 * Provides a public static interface to the Metric datastore for managing
 * metrics (performance measurements tracked for distributors during distribution
 * periods, used to calculate shares of reward pools).
 *
 * @method static MetricDatastore getContainedInstance() Gets the underlying datastore instance
 * @method static void update(array $args) Updates a metric record
 * @method static void create(int $id, array $args) Creates a new metric record
 * @method static array getDataFromModel(Metric $model) Converts model to array
 * @method static Metric buildModelFromArray(array $data) Builds model from array
 * @method static Metric getById(int $id) Gets metric by ID
 * @method static int countAndWhere(array $args) Counts records matching criteria
 * @method static Metric[] andWhere(array $args) Queries records matching criteria
 *
 * @package Siren\Metrics\Core\Facades
 */
class Metrics extends Facade
{
    use WithDatastoreFacadeMethods;
    use WithDatastorePrimaryKeyFacadeMethods;
    use WithModelAdapterFacadeMethods;
    use WithInstance;

    /** @inheritDoc */
    protected function getModelAdapterInstance(): string
    {
        return MetricAdapter::class;
    }

    /** @inheritDoc */
    protected function abstractInstance(): string
    {
        return MetricDatastore::class;
    }
}