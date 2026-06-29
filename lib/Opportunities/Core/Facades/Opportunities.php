<?php

namespace Siren\Opportunities\Core\Facades;

use Siren\Vendor\PHPNomad\Database\Traits\WithModelAdapterFacadeMethods;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreFacadeMethods;
use Siren\Vendor\PHPNomad\Facade\Abstracts\Facade;
use Siren\Vendor\PHPNomad\Singleton\Traits\WithInstance;
use Siren\Opportunities\Core\Datastores\Opportunity\Interfaces\OpportunityDatastore;
use Siren\Opportunities\Core\Models\Adapters\OpportunityAdapter;
use Siren\Opportunities\Core\Models\Opportunity;

/**
 * Facade for OpportunityDatastore.
 *
 * Provides a public static interface to the Opportunity datastore for managing
 * opportunity records (potential engagement touchpoints before they're confirmed as engagements).
 *
 * @method static OpportunityDatastore getContainedInstance() Gets the underlying datastore instance
 * @method static void update(array $args) Updates an opportunity record
 * @method static void create(array $args) Creates a new opportunity record
 * @method static array getDataFromModel(Opportunity $model) Converts model to array
 * @method static Opportunity buildModelFromArray(array $data) Builds model from array
 * @method static Opportunity getById(int $id) Gets opportunity by ID
 * @method static int countAndWhere(array $args) Counts records matching criteria
 * @method static Opportunity[] andWhere(array $args) Queries records matching criteria
 *
 * @package Siren\Opportunities\Core\Facades
 */
class Opportunities extends Facade
{
    use WithDatastoreFacadeMethods;
    use WithModelAdapterFacadeMethods;
    use WithInstance;

    /** @inheritDoc */
    protected function getModelAdapterInstance(): string
    {
        return OpportunityAdapter::class;
    }

    /** @inheritDoc */
    protected function abstractInstance(): string
    {
        return OpportunityDatastore::class;
    }
}