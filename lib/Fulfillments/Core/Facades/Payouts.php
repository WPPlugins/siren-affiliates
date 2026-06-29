<?php

namespace Siren\Fulfillments\Core\Facades;

use Siren\Vendor\PHPNomad\Database\Traits\WithModelAdapterFacadeMethods;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreFacadeMethods;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastorePrimaryKeyFacadeMethods;
use Siren\Vendor\PHPNomad\Facade\Abstracts\Facade;
use Siren\Vendor\PHPNomad\Singleton\Traits\WithInstance;
use Siren\Fulfillments\Core\Datastores\Payout\Interfaces\PayoutDatastore;
use Siren\Fulfillments\Core\Models\Adapters\PayoutAdapter;
use Siren\Fulfillments\Core\Models\Payout;

/**
 * Facade for PayoutDatastore.
 *
 * Provides a public static interface to the Payout datastore for managing
 * payout records (individual payment entries within a fulfillment that specify
 * the exact amounts disbursed to each collaborator).
 *
 * @method static PayoutDatastore getContainedInstance() Gets the underlying datastore instance
 * @method static void update(array $args) Updates a payout record
 * @method static void create(int $id, array $args) Creates a new payout record
 * @method static array getDataFromModel(Payout $model) Converts model to array
 * @method static Payout buildModelFromArray(array $data) Builds model from array
 * @method static Payout getById(int $id) Gets payout by ID
 * @method static int countAndWhere(array $args) Counts records matching criteria
 * @method static Payout[] andWhere(array $args) Queries records matching criteria
 *
 * @package Siren\Fulfillments\Core\Facades
 */
class Payouts extends Facade
{
    use WithDatastoreFacadeMethods;
    use WithDatastorePrimaryKeyFacadeMethods;
    use WithModelAdapterFacadeMethods;
    use WithInstance;

    /** @inheritDoc */
    protected function getModelAdapterInstance(): string
    {
        return PayoutAdapter::class;
    }

    /** @inheritDoc */
    protected function abstractInstance(): string
    {
        return PayoutDatastore::class;
    }
}