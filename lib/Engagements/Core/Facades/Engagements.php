<?php

namespace Siren\Engagements\Core\Facades;

use Siren\Vendor\PHPNomad\Database\Traits\WithModelAdapterFacadeMethods;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreFacadeMethods;
use Siren\Vendor\PHPNomad\Facade\Abstracts\Facade;
use Siren\Vendor\PHPNomad\Singleton\Traits\WithInstance;
use Siren\Engagements\Core\Datastores\Engagement\Interfaces\EngagementDatastore;
use Siren\Engagements\Core\Models\Adapters\EngagementAdapter;
use Siren\Engagements\Core\Models\Engagement;

/**
 * Facade for EngagementDatastore.
 *
 * Provides a public static interface to the Engagement datastore for managing
 * engagement records (tracking events like site visits, coupon usage, etc.).
 *
 * @method static EngagementDatastore getContainedInstance() Gets the underlying datastore instance
 * @method static void update(array $args) Updates an engagement record
 * @method static void create(array $args) Creates a new engagement record
 * @method static array getDataFromModel(Engagement $model) Converts model to array
 * @method static Engagement buildModelFromArray(array $data) Builds model from array
 * @method static Engagement getById(int $id) Gets engagement by ID
 * @method static int countAndWhere(array $args) Counts records matching criteria
 * @method static Engagement[] andWhere(array $args) Queries records matching criteria
 *
 * @package Siren\Engagements\Core\Facades
 *
 * To extend this facade, bind your custom implementation to EngagementDatastore in the DI container.
 */
class Engagements extends Facade
{
    use WithDatastoreFacadeMethods;
    use WithModelAdapterFacadeMethods;
    use WithInstance;

    /** @inheritDoc */
    protected function getModelAdapterInstance(): string
    {
        return EngagementAdapter::class;
    }

    /** @inheritDoc */
    protected function abstractInstance(): string
    {
        return EngagementDatastore::class;
    }
}