<?php

namespace Siren\Distributions\Core\Facades;

use Siren\Vendor\PHPNomad\Database\Traits\WithModelAdapterFacadeMethods;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreFacadeMethods;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastorePrimaryKeyFacadeMethods;
use Siren\Vendor\PHPNomad\Facade\Abstracts\Facade;
use Siren\Vendor\PHPNomad\Singleton\Traits\WithInstance;
use Siren\Distributions\Core\Datastores\Distribution\Interfaces\DistributionDatastore;
use Siren\Distributions\Core\Models\Adapters\DistributionAdapter;
use Siren\Distributions\Core\Models\Distribution;

/**
 * Facade for DistributionDatastore.
 *
 * Provides a public static interface to the Distribution datastore for managing
 * distributions (scheduled reward systems that track aggregate performance over time
 * and pay collaborators based on historical metrics).
 *
 * @method static DistributionDatastore getContainedInstance() Gets the underlying datastore instance
 * @method static void update(array $args) Updates a distribution record
 * @method static void create(int $id, array $args) Creates a new distribution record
 * @method static array getDataFromModel(Distribution $model) Converts model to array
 * @method static Distribution buildModelFromArray(array $data) Builds model from array
 * @method static Distribution getById(int $id) Gets distribution by ID
 * @method static int countAndWhere(array $args) Counts records matching criteria
 * @method static Distribution[] andWhere(array $args) Queries records matching criteria
 *
 * @package Siren\Distributions\Core\Facades
 */
class Distributions extends Facade
{
    use WithDatastoreFacadeMethods;
    use WithDatastorePrimaryKeyFacadeMethods;
    use WithModelAdapterFacadeMethods;
    use WithInstance;

    /** @inheritDoc */
    protected function getModelAdapterInstance(): string
    {
        return DistributionAdapter::class;
    }

    /** @inheritDoc */
    protected function abstractInstance(): string
    {
        return DistributionDatastore::class;
    }
}