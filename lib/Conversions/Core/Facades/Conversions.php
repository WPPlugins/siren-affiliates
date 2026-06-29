<?php

namespace Siren\Conversions\Core\Facades;

use Siren\Vendor\PHPNomad\Database\Traits\WithModelAdapterFacadeMethods;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreFacadeMethods;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastorePrimaryKeyFacadeMethods;
use Siren\Vendor\PHPNomad\Facade\Abstracts\Facade;
use Siren\Vendor\PHPNomad\Singleton\Traits\WithInstance;
use Siren\Conversions\Core\Datastores\Conversion\Interfaces\ConversionDatastore;
use Siren\Conversions\Core\Models\Adapters\ConversionAdapter;
use Siren\Conversions\Core\Models\Conversion;

/**
 * Facade for ConversionDatastore.
 *
 * Provides a public static interface to the Conversion datastore for managing
 * conversion records (sales, leads, recurring payments, etc.).
 *
 * @method static ConversionDatastore getContainedInstance() Gets the underlying datastore instance
 * @method static void update(array $args) Updates a conversion record
 * @method static void create(array $args) Creates a new conversion record
 * @method static array getDataFromModel(Conversion $model) Converts model to array
 * @method static Conversion buildModelFromArray(array $data) Builds model from array
 * @method static Conversion getById(int $id) Gets conversion by ID
 * @method static int countAndWhere(array $args) Counts records matching criteria
 * @method static Conversion[] andWhere(array $args) Queries records matching criteria
 *
 * @package Siren\Conversions\Core\Facades
 *
 * To extend this facade, bind your custom implementation to ConversionDatastore in the DI container.
 */
class Conversions extends Facade
{
    use WithDatastoreFacadeMethods;
    use WithDatastorePrimaryKeyFacadeMethods;
    use WithModelAdapterFacadeMethods;
    use WithInstance;

    /** @inheritDoc */
    protected function getModelAdapterInstance(): string
    {
        return ConversionAdapter::class;
    }

    /** @inheritDoc */
    protected function abstractInstance(): string
    {
        return ConversionDatastore::class;
    }
}