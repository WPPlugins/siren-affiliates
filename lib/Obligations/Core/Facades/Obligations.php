<?php

namespace Siren\Obligations\Core\Facades;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Database\Traits\WithModelAdapterFacadeMethods;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreFacadeMethods;
use Siren\Vendor\PHPNomad\Facade\Abstracts\Facade;
use Siren\Vendor\PHPNomad\Singleton\Traits\WithInstance;
use Siren\Obligations\Core\Datastores\Obligation\Interfaces\ObligationDatastore;
use Siren\Obligations\Core\Models\Adapters\ObligationAdapter;
use Siren\Obligations\Core\Models\Obligation;

/**
 * Facade for ObligationDatastore.
 *
 * Provides a public static interface to the Obligation datastore for managing
 * obligation records (payment commitments owed to collaborators).
 *
 * @method static ObligationDatastore getContainedInstance() Gets the underlying datastore instance
 * @method static void update(array $args) Updates an obligation record
 * @method static void create(array $args) Creates a new obligation record
 * @method static array getDataFromModel(Obligation $model) Converts model to array
 * @method static Obligation buildModelFromArray(array $data) Builds model from array
 * @method static Obligation getById(int $id) Gets obligation by ID
 * @method static int countAndWhere(array $args) Counts records matching criteria
 * @method static Obligation[] andWhere(array $args) Queries records matching criteria
 *
 * @package Siren\Obligations\Core\Facades
 */
class Obligations extends Facade
{
    use WithDatastoreFacadeMethods;
    use WithModelAdapterFacadeMethods;
    use WithInstance;

    /** @inheritDoc */
    protected function getModelAdapterInstance(): string
    {
        return ObligationAdapter::class;
    }

    /** @inheritDoc */
    protected function abstractInstance(): string
    {
        return ObligationDatastore::class;
    }

    /**
     * Finds and retrieves an obligation record by its unique ID.
     *
     * Queries the underlying datastore to locate a specific obligation (payment commitment
     * owed to a collaborator) and returns it as an Obligation model. If no record exists
     * with the given ID, a RecordNotFoundException is thrown.
     *
     * @param int $id The unique identifier of the obligation record to retrieve
     * @return Obligation The obligation model matching the specified ID
     * @throws RecordNotFoundException When no obligation exists with the specified ID
     * @throws DatastoreErrorException When a datastore operation fails
     */
    public static function find(int $id)
    {
        return static::getFacadeInstance()->find($id);
    }
}