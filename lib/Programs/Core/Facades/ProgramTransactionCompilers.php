<?php

namespace Siren\Programs\Core\Facades;

use Siren\Vendor\PHPNomad\Database\Traits\WithModelAdapterFacadeMethods;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreFacadeMethods;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastorePrimaryKeyFacadeMethods;
use Siren\Vendor\PHPNomad\Facade\Abstracts\Facade;
use Siren\Vendor\PHPNomad\Singleton\Traits\WithInstance;
use Siren\Programs\Core\Datastores\ProgramTransactionCompilers\Interfaces\ProgramTransactionCompilerDatastore;
use Siren\Programs\Core\Models\Adapters\ProgramTransactionCompilerAdapter;
use Siren\Programs\Core\Models\ProgramTransactionCompiler;

/**
 * Facade for ProgramTransactionCompilerDatastore.
 *
 * Provides a public static interface to the ProgramTransactionCompiler datastore for managing
 * transaction compiler configurations per program (defines which transaction compilers are
 * used to calculate payments and obligations for each program).
 *
 * @method static ProgramTransactionCompilerDatastore getContainedInstance() Gets the underlying datastore instance
 * @method static void update(array $args) Updates a program transaction compiler record
 * @method static void create(array $args) Creates a new program transaction compiler record
 * @method static array getDataFromModel(ProgramTransactionCompiler $model) Converts model to array
 * @method static ProgramTransactionCompiler buildModelFromArray(array $data) Builds model from array
 * @method static ProgramTransactionCompiler getById(int $id) Gets program transaction compiler by ID
 * @method static int countAndWhere(array $args) Counts records matching criteria
 * @method static ProgramTransactionCompiler[] andWhere(array $args) Queries records matching criteria
 *
 * @package Siren\Programs\Core\Facades
 */
class ProgramTransactionCompilers extends Facade
{
    use WithDatastoreFacadeMethods;
    use WithDatastorePrimaryKeyFacadeMethods;
    use WithModelAdapterFacadeMethods;
    use WithInstance;

    /**
     * Gets all transaction compilers configured for a program.
     *
     * @param int $programId
     * @return ProgramTransactionCompiler[]
     * @throws DatastoreErrorException
     */
    public static function getProgramTransactionCompilers(int $programId): array
    {
        return static::instance()->getContainedInstance()->getProgramTransactionCompilers($programId);
    }

    /** @inheritDoc */
    protected function getModelAdapterInstance(): string
    {
        return ProgramTransactionCompilerAdapter::class;
    }

    /** @inheritDoc */
    protected function abstractInstance(): string
    {
        return ProgramTransactionCompilerDatastore::class;
    }
}
