<?php

namespace Siren\Distributions\Core\Facades;

use Siren\Vendor\PHPNomad\Database\Traits\WithModelAdapterFacadeMethods;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreFacadeMethods;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastorePrimaryKeyFacadeMethods;
use Siren\Vendor\PHPNomad\Facade\Abstracts\Facade;
use Siren\Vendor\PHPNomad\Singleton\Traits\WithInstance;
use Siren\Distributions\Core\Datastores\DistributionTransactionCompilers\Interfaces\DistributionTransactionCompilerDatastore;
use Siren\Distributions\Core\Models\Adapters\DistributionTransactionCompilerAdapter;
use Siren\Distributions\Core\Models\DistributionTransactionCompiler;

/**
 * Facade for DistributionTransactionCompilerDatastore.
 *
 * Provides a public static interface to the DistributionTransactionCompiler datastore for managing
 * transaction compiler configurations per distribution (defines which compilers calculate
 * obligations when a distribution triggers on its schedule).
 *
 * @method static DistributionTransactionCompilerDatastore getContainedInstance() Gets the underlying datastore instance
 * @method static void update(array $args) Updates a distribution transaction compiler record
 * @method static void create(array $args) Creates a new distribution transaction compiler record
 * @method static array getDataFromModel(DistributionTransactionCompiler $model) Converts model to array
 * @method static DistributionTransactionCompiler buildModelFromArray(array $data) Builds model from array
 * @method static DistributionTransactionCompiler getById(int $id) Gets distribution transaction compiler by ID
 * @method static int countAndWhere(array $args) Counts records matching criteria
 * @method static DistributionTransactionCompiler[] andWhere(array $args) Queries records matching criteria
 *
 * @package Siren\Distributions\Core\Facades
 */
class DistributionTransactionCompilers extends Facade
{
    use WithDatastoreFacadeMethods;
    use WithDatastorePrimaryKeyFacadeMethods;
    use WithModelAdapterFacadeMethods;
    use WithInstance;

    /**
     * Gets all transaction compilers configured for a distribution.
     *
     * @param int $distributionId
     * @return DistributionTransactionCompiler[]
     * @throws DatastoreErrorException
     */
    public static function getDistributionTransactionCompilers(int $distributionId): array
    {
        return static::instance()->getContainedInstance()->getDistributionTransactionCompilers($distributionId);
    }

    /** @inheritDoc */
    protected function getModelAdapterInstance(): string
    {
        return DistributionTransactionCompilerAdapter::class;
    }

    /** @inheritDoc */
    protected function abstractInstance(): string
    {
        return DistributionTransactionCompilerDatastore::class;
    }
}
