<?php

namespace Siren\Programs\Core\Facades;

use Siren\Vendor\PHPNomad\Database\Traits\WithModelAdapterFacadeMethods;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreFacadeMethods;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastorePrimaryKeyFacadeMethods;
use Siren\Vendor\PHPNomad\Facade\Abstracts\Facade;
use Siren\Vendor\PHPNomad\Singleton\Traits\WithInstance;
use Siren\Programs\Core\Datastores\Program\Interfaces\ProgramDatastore;
use Siren\Programs\Core\Models\Adapters\ProgramAdapter;
use Siren\Programs\Core\Models\Program;

/**
 * Facade for ProgramDatastore.
 *
 * Provides a public static interface to the Program datastore for managing
 * programs (incentive/affiliate programs that define how collaborators are
 * rewarded for their contributions).
 *
 * @method static ProgramDatastore getContainedInstance() Gets the underlying datastore instance
 * @method static void update(array $args) Updates a program record
 * @method static void create(int $id, array $args) Creates a new program record
 * @method static array getDataFromModel(Program $model) Converts model to array
 * @method static Program buildModelFromArray(array $data) Builds model from array
 * @method static Program getById(int $id) Gets program by ID
 * @method static int countAndWhere(array $args) Counts records matching criteria
 * @method static Program[] andWhere(array $args) Queries records matching criteria
 *
 * @package Siren\Programs\Core\Facades
 */
class Programs extends Facade
{
    use WithDatastoreFacadeMethods;
    use WithDatastorePrimaryKeyFacadeMethods;
    use WithModelAdapterFacadeMethods;
    use WithInstance;

    /**
     * Gets all programs a collaborator belongs to.
     *
     * @param int $collaboratorId The ID of the collaborator
     * @param int $limit Maximum number of programs to return
     * @param int $offset Number of programs to skip
     * @return Program[] Array of programs the collaborator belongs to
     * @throws DatastoreErrorException If a database error occurs
     */
    public static function getCollaboratorPrograms(int $collaboratorId, int $limit = 10, int $offset = 0): array
    {
        return static::instance()->getContainedInstance()->getCollaboratorPrograms($collaboratorId, $limit, $offset);
    }

    protected function abstractInstance(): string
    {
        return ProgramDatastore::class;
    }

    protected function getModelAdapterInstance(): string
    {
        return ProgramAdapter::class;
    }
}