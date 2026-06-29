<?php

namespace Siren\ProgramGroups\Core\Facades;

use Siren\Vendor\PHPNomad\Database\Traits\WithModelAdapterFacadeMethods;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreFacadeMethods;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastorePrimaryKeyFacadeMethods;
use Siren\Vendor\PHPNomad\Facade\Abstracts\Facade;
use Siren\Vendor\PHPNomad\Singleton\Traits\WithInstance;
use Siren\ProgramGroups\Core\Datastores\ProgramGroup\Interfaces\ProgramGroupDatastore;
use Siren\ProgramGroups\Core\Models\Adapters\ProgramGroupAdapter;
use Siren\ProgramGroups\Core\Models\ProgramGroup;

/**
 * Facade for ProgramGroupDatastore.
 *
 * Provides a public static interface to the ProgramGroup datastore for managing
 * program groups (organizational containers that allow multiple programs to share
 * a common registration form and dashboard).
 *
 * @method static ProgramGroupDatastore getContainedInstance() Gets the underlying datastore instance
 * @method static void update(array $args) Updates a program group record
 * @method static void create(array $args) Creates a new program group record
 * @method static array getDataFromModel(ProgramGroup $model) Converts model to array
 * @method static ProgramGroup buildModelFromArray(array $data) Builds model from array
 * @method static ProgramGroup getById(int $id) Gets program group by ID
 * @method static int countAndWhere(array $args) Counts records matching criteria
 * @method static ProgramGroup[] andWhere(array $args) Queries records matching criteria
 *
 * @package Siren\ProgramGroups\Core\Facades
 */
class ProgramGroups extends Facade
{
    use WithDatastoreFacadeMethods;
    use WithDatastorePrimaryKeyFacadeMethods;
    use WithModelAdapterFacadeMethods;
    use WithInstance;

    /** @inheritDoc */
    protected function getModelAdapterInstance(): string
    {
        return ProgramGroupAdapter::class;
    }

    /** @inheritDoc */
    protected function abstractInstance(): string
    {
        return ProgramGroupDatastore::class;
    }
}
