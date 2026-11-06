<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 06-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Datastore\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DuplicateEntryException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;

/**
 * @template T of <DataModel>
 */
interface Datastore
{
    /**
     * Insert a new record and return the instance.
     *
     * @param array<string, mixed> $attributes
     * @return T The created model.
     * @throws DuplicateEntryException
     * @throws DatastoreErrorException
     */
    public function create(array $attributes): DataModel;

    /**
     * Update a record in the database.
     *
     * @param array<string, int> $ids
     * @param array<string, mixed> $attributes
     * @return void
     * @throws RecordNotFoundException
     * @throws DatastoreErrorException
     */
    public function updateCompound(array $ids, array $attributes): void;
}
