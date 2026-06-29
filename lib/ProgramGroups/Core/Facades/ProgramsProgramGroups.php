<?php

namespace Siren\ProgramGroups\Core\Facades;

use Siren\Vendor\PHPNomad\Database\Traits\WithModelAdapterFacadeMethods;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreFacadeMethods;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastorePrimaryKeyFacadeMethods;
use Siren\Vendor\PHPNomad\Facade\Abstracts\Facade;
use Siren\Vendor\PHPNomad\Singleton\Traits\WithInstance;
use Siren\Programs\Core\Models\Program;
use Siren\ProgramGroups\Core\Datastores\ProgramsProgramGroups\Interfaces\ProgramsProgramGroupsDatastore;
use Siren\ProgramGroups\Core\Models\Adapters\ProgramProgramGroupAdapter;
use Siren\ProgramGroups\Core\Models\ProgramGroup;
use Siren\ProgramGroups\Core\Models\ProgramProgramGroup;

/**
 * Facade for ProgramsProgramGroupsDatastore.
 *
 * Provides a public static interface to the ProgramsProgramGroups datastore for managing
 * the relationships between programs and program groups (which programs belong to which groups).
 *
 * @method static ProgramsProgramGroupsDatastore getContainedInstance() Gets the underlying datastore instance
 * @method static void update(array $args) Updates a program-group relationship record
 * @method static void create(array $args) Creates a new program-group relationship record
 * @method static array getDataFromModel(ProgramProgramGroup $model) Converts model to array
 * @method static ProgramProgramGroup buildModelFromArray(array $data) Builds model from array
 * @method static ProgramProgramGroup getById(int $programId) Gets relationship by program ID (primary key)
 * @method static int countAndWhere(array $args) Counts records matching criteria
 * @method static ProgramProgramGroup[] andWhere(array $args) Queries records matching criteria
 *
 * @package Siren\ProgramGroups\Core\Facades
 */
class ProgramsProgramGroups extends Facade
{
    use WithDatastoreFacadeMethods;
    use WithDatastorePrimaryKeyFacadeMethods;
    use WithModelAdapterFacadeMethods;
    use WithInstance;

    /**
     * Get all programs for a specific group.
     *
     * @param int $groupId
     * @return Program[]
     * @throws DatastoreErrorException
     */
    public static function getProgramsForGroup(int $groupId): array
    {
        return static::instance()->getContainedInstance()->getProgramsForGroup($groupId);
    }

    /**
     * Get the program group for a specific program.
     *
     * @param int $programId
     * @return ProgramGroup|null Returns null if program is not in a group
     * @throws DatastoreErrorException
     */
    public static function getProgramGroupForProgram(int $programId): ?ProgramGroup
    {
        return static::instance()->getContainedInstance()->getProgramGroupForProgram($programId);
    }

    /** @inheritDoc */
    protected function getModelAdapterInstance(): string
    {
        return ProgramProgramGroupAdapter::class;
    }

    /** @inheritDoc */
    protected function abstractInstance(): string
    {
        return ProgramsProgramGroupsDatastore::class;
    }
}
