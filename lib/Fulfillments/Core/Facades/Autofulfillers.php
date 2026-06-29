<?php

namespace Siren\Fulfillments\Core\Facades;

use Siren\Vendor\PHPNomad\Database\Traits\WithModelAdapterFacadeMethods;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreFacadeMethods;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastorePrimaryKeyFacadeMethods;
use Siren\Vendor\PHPNomad\Facade\Abstracts\Facade;
use Siren\Vendor\PHPNomad\Singleton\Traits\WithInstance;
use Siren\Fulfillments\Core\Datastores\Autofulfiller\Interfaces\AutofulfillerDatastore;
use Siren\Fulfillments\Core\Models\Adapters\AutofulfillerAdapter;
use Siren\Fulfillments\Core\Models\Autofulfiller;

/**
 * Facade for AutofulfillerDatastore.
 *
 * Provides a public static interface to the Autofulfiller datastore for managing
 * automatic fulfillment configurations (rules that automatically trigger fulfillment
 * processing based on accumulated obligation amounts per currency).
 *
 * @method static AutofulfillerDatastore getContainedInstance() Gets the underlying datastore instance
 * @method static void update(array $args) Updates an autofulfiller record
 * @method static void create(array $args) Creates a new autofulfiller record
 * @method static array getDataFromModel(Autofulfiller $model) Converts model to array
 * @method static Autofulfiller buildModelFromArray(array $data) Builds model from array
 * @method static Autofulfiller getById(string $currency) Gets autofulfiller by currency (primary key)
 * @method static int countAndWhere(array $args) Counts records matching criteria
 * @method static Autofulfiller[] andWhere(array $args) Queries records matching criteria
 *
 * @package Siren\Fulfillments\Core\Facades
 */
class Autofulfillers extends Facade
{
    use WithDatastoreFacadeMethods;
    use WithDatastorePrimaryKeyFacadeMethods;
    use WithModelAdapterFacadeMethods;
    use WithInstance;

    /** @inheritDoc */
    protected function getModelAdapterInstance(): string
    {
        return AutofulfillerAdapter::class;
    }

    /** @inheritDoc */
    protected function abstractInstance(): string
    {
        return AutofulfillerDatastore::class;
    }
}
