<?php

namespace Siren\Fulfillments\Core\Facades;

use Siren\Vendor\PHPNomad\Database\Traits\WithModelAdapterFacadeMethods;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreFacadeMethods;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastorePrimaryKeyFacadeMethods;
use Siren\Vendor\PHPNomad\Facade\Abstracts\Facade;
use Siren\Vendor\PHPNomad\Singleton\Traits\WithInstance;
use Siren\Fulfillments\Core\Datastores\Fulfillment\Interfaces\FulfillmentDatastore;
use Siren\Fulfillments\Core\Models\Adapters\FulfillmentAdapter;
use Siren\Fulfillments\Core\Models\Fulfillment;

/**
 * Facade for FulfillmentDatastore.
 *
 * Provides a public static interface to the Fulfillment datastore for managing
 * fulfillment records (the final stage where accumulated obligations are compiled
 * and prepared for payout to collaborators).
 *
 * @method static FulfillmentDatastore getContainedInstance() Gets the underlying datastore instance
 * @method static void update(array $args) Updates a fulfillment record
 * @method static void create(int $id, array $args) Creates a new fulfillment record
 * @method static array getDataFromModel(Fulfillment $model) Converts model to array
 * @method static Fulfillment buildModelFromArray(array $data) Builds model from array
 * @method static Fulfillment getById(int $id) Gets fulfillment by ID
 * @method static int countAndWhere(array $args) Counts records matching criteria
 * @method static Fulfillment[] andWhere(array $args) Queries records matching criteria
 *
 * @package Siren\Fulfillments\Core\Facades
 */
class Fulfillments extends Facade
{
    use WithDatastoreFacadeMethods;
    use WithDatastorePrimaryKeyFacadeMethods;
    use WithModelAdapterFacadeMethods;
    use WithInstance;

    /** @inheritDoc */
    protected function getModelAdapterInstance(): string
    {
        return FulfillmentAdapter::class;
    }

    /** @inheritDoc */
    protected function abstractInstance(): string
    {
        return FulfillmentDatastore::class;
    }
}