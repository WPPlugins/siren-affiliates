<?php

namespace Siren\Distributions\Core\Facades;

use Siren\Vendor\PHPNomad\Database\Traits\WithModelAdapterFacadeMethods;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreFacadeMethods;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastorePrimaryKeyFacadeMethods;
use Siren\Vendor\PHPNomad\Facade\Abstracts\Facade;
use Siren\Vendor\PHPNomad\Singleton\Traits\WithInstance;
use Siren\Distributions\Core\Datastores\Allocation\Interfaces\AllocationDatastore;
use Siren\Distributions\Core\Models\Adapters\AllocationAdapter;
use Siren\Distributions\Core\Models\Allocation;

/**
 * Facade for AllocationDatastore.
 *
 * Provides a public static interface to the Allocation datastore for managing
 * allocations (records tracking funds or amounts allocated to a distribution's
 * reward pool during a specific distribution period).
 *
 * @method static AllocationDatastore getContainedInstance() Gets the underlying datastore instance
 * @method static void update(array $args) Updates an allocation record
 * @method static void create(int $id, array $args) Creates a new allocation record
 * @method static array getDataFromModel(Allocation $model) Converts model to array
 * @method static Allocation buildModelFromArray(array $data) Builds model from array
 * @method static Allocation getById(int $id) Gets allocation by ID
 * @method static int countAndWhere(array $args) Counts records matching criteria
 * @method static Allocation[] andWhere(array $args) Queries records matching criteria
 *
 * @package Siren\Distributions\Core\Facades
 */
class Allocations extends Facade
{
    use WithDatastoreFacadeMethods;
    use WithDatastorePrimaryKeyFacadeMethods;
    use WithModelAdapterFacadeMethods;
    use WithInstance;

    /** @inheritDoc */
    protected function getModelAdapterInstance(): string
    {
        return AllocationAdapter::class;
    }

    /** @inheritDoc */
    protected function abstractInstance(): string
    {
        return AllocationDatastore::class;
    }
}