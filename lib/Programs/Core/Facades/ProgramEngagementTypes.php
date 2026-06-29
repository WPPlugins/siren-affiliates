<?php

namespace Siren\Programs\Core\Facades;

use Siren\Vendor\PHPNomad\Database\Traits\WithModelAdapterFacadeMethods;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreFacadeMethods;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastorePrimaryKeyFacadeMethods;
use Siren\Vendor\PHPNomad\Facade\Abstracts\Facade;
use Siren\Vendor\PHPNomad\Singleton\Traits\WithInstance;
use Siren\Programs\Core\Datastores\ProgramEngagementTypes\Interfaces\ProgramEngagementTypeDatastore;
use Siren\Programs\Core\Models\Adapters\ProgramEngagementTypeAdapter;
use Siren\Programs\Core\Models\ProgramEngagementType;

/**
 * Facade for ProgramEngagementTypeDatastore.
 *
 * Provides a public static interface to the ProgramEngagementType datastore for managing
 * engagement type configurations per program (defines which types of engagements are tracked
 * and how they're weighted or scored within each program).
 *
 * @method static ProgramEngagementTypeDatastore getContainedInstance() Gets the underlying datastore instance
 * @method static void update(array $args) Updates a program engagement type record
 * @method static void create(array $args) Creates a new program engagement type record
 * @method static array getDataFromModel(ProgramEngagementType $model) Converts model to array
 * @method static ProgramEngagementType buildModelFromArray(array $data) Builds model from array
 * @method static ProgramEngagementType getById(int $id) Gets program engagement type by ID
 * @method static int countAndWhere(array $args) Counts records matching criteria
 * @method static ProgramEngagementType[] andWhere(array $args) Queries records matching criteria
 *
 * @package Siren\Programs\Core\Facades
 */
class ProgramEngagementTypes extends Facade
{
    use WithDatastoreFacadeMethods;
    use WithDatastorePrimaryKeyFacadeMethods;
    use WithModelAdapterFacadeMethods;
    use WithInstance;

    /**
     * Gets the engagement type configuration for a specific program and engagement type.
     *
     * @param int $programId
     * @param string $engagementType
     * @return ProgramEngagementType
     * @throws RecordNotFoundException
     * @throws DatastoreErrorException
     */
    public static function getEngagementTypeForProgram(int $programId, string $engagementType): ProgramEngagementType
    {
        return static::instance()->getContainedInstance()->getEngagementTypeForProgram($programId, $engagementType);
    }

    /**
     * Gets all engagement types configured for a program.
     *
     * @param int $programId
     * @return ProgramEngagementType[]
     * @throws DatastoreErrorException
     */
    public static function getProgramEngagementTypes(int $programId): array
    {
        return static::instance()->getContainedInstance()->getProgramEngagementTypes($programId);
    }

    /** @inheritDoc */
    protected function getModelAdapterInstance(): string
    {
        return ProgramEngagementTypeAdapter::class;
    }

    /** @inheritDoc */
    protected function abstractInstance(): string
    {
        return ProgramEngagementTypeDatastore::class;
    }
}
