<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 19-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Datastore\Traits;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DuplicateEntryException;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasPrimaryKey;

/**
 * @template TModel of DataModel
 * @method static instance()
 * @method DatastoreHasPrimaryKey getContainedInstance()
 */
trait WithDatastorePrimaryKeyFacadeMethods
{
    private static function getDatastoreHasPrimaryKeyInstance(): DatastoreHasPrimaryKey
    {
        return static::instance()->getContainedInstance();
    }

    /**
     * Retrieve a record by its primary key.
     *
     * @param mixed $id
     * @return DataModel
     * @throws DatastoreErrorException
     * @throws RecordNotFoundException
     */
    public static function find(int $id): DataModel
    {
        return static::getDatastoreHasPrimaryKeyInstance()->find($id);
    }

    /**
     * Update a record in the database.
     *
     * @param mixed $id
     * @param array<string, mixed> $attributes
     * @return void
     * @throws RecordNotFoundException
     * @throws DuplicateEntryException
     * @throws DatastoreErrorException
     */
    public static function update($id, array $attributes): void
    {
        static::getDatastoreHasPrimaryKeyInstance()->update($id, $attributes);
    }

    /**
     * Delete a record from the database.
     *
     * @param mixed $id
     * @return void
     * @throws DatastoreErrorException
     */
    public static function delete($id): void
    {
        static::getDatastoreHasPrimaryKeyInstance()->delete($id);
    }
}