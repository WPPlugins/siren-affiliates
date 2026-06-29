<?php

namespace Siren\Distributions\Core\Facades;

use Siren\Vendor\PHPNomad\Database\Traits\WithModelAdapterFacadeMethods;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreFacadeMethods;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastorePrimaryKeyFacadeMethods;
use Siren\Vendor\PHPNomad\Facade\Abstracts\Facade;
use Siren\Vendor\PHPNomad\Singleton\Traits\WithInstance;
use Siren\Distributions\Core\Datastores\Distributor\Interfaces\DistributorDatastore;
use Siren\Distributions\Core\Models\Adapters\DistributorAdapter;
use Siren\Distributions\Core\Models\Distributor;

/**
 * Facade for DistributorDatastore.
 *
 * Provides a public static interface to the Distributor datastore for managing
 * distributors (the core configuration defining which collaborators participate
 * in a distribution and how metrics are tracked).
 *
 * @method static DistributorDatastore getContainedInstance() Gets the underlying datastore instance
 * @method static void update(array $args) Updates a distributor record
 * @method static void create(int $id, array $args) Creates a new distributor record
 * @method static array getDataFromModel(Distributor $model) Converts model to array
 * @method static Distributor buildModelFromArray(array $data) Builds model from array
 * @method static Distributor getById(int $id) Gets distributor by ID
 * @method static int countAndWhere(array $args) Counts records matching criteria
 * @method static Distributor[] andWhere(array $args) Queries records matching criteria
 *
 * @package Siren\Distributions\Core\Facades
 */
class Distributors extends Facade
{
    use WithDatastoreFacadeMethods;
    use WithDatastorePrimaryKeyFacadeMethods;
    use WithModelAdapterFacadeMethods;
    use WithInstance;

    /**
     * Gets all distributors a collaborator belongs to.
     *
     * @param int $collaboratorId The ID of the collaborator
     * @param int $limit Maximum number of distributors to return
     * @param int $offset Number of distributors to skip
     * @return Distributor[] Array of distributors the collaborator belongs to
     * @throws DatastoreErrorException If a database error occurs
     */
    public static function getCollaboratorDistributors(int $collaboratorId, int $limit = 10, int $offset = 0): array
    {
        return static::instance()->getContainedInstance()->getCollaboratorDistributors($collaboratorId, $limit, $offset);
    }

    protected function abstractInstance(): string
    {
        return DistributorDatastore::class;
    }

    protected function getModelAdapterInstance(): string
    {
        return DistributorAdapter::class;
    }
}
