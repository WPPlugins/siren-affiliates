<?php

namespace Siren\Collaborators\Core\Datastores\Collaborator\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DuplicateEntryException;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasCounts;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasPrimaryKey;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasWhere;
use Siren\Collaborators\Core\Models\Collaborator;

/**
 * @method Collaborator create(array $args)
 */
interface CollaboratorDatastore extends Datastore, DatastoreHasWhere, DatastoreHasCounts, DatastoreHasPrimaryKey
{
    /**
     * Gets the specified collaborator by their email address.
     *
     * @param string $email
     * @return Collaborator
     * @throws RecordNotFoundException
     */
    public function getByEmail(string $email): Collaborator;

    /**
     * Gets all the collaborators in a specific group.
     *
     * @param int $programId
     * @param int $limit
     * @param int $offset
     * @return Collaborator[]
     */
    public function getCollaboratorsInProgram(int $programId, int $limit = 10, int $offset = 0): array;

    /**
     * Adds the specified collaborator to the specified group.
     *
     * @param int $collaboratorId
     * @param int $programId
     * @return void
     * @throws DuplicateEntryException
     */
    public function addCollaboratorToProgram(int $collaboratorId, int $programId): void;

    /**
     * Removes the specified collaborator from the specified group.
     *
     * @param int $collaboratorId
     * @param int $programId
     * @return void
     */
    public function removeCollaboratorFromProgram(int $collaboratorId, int $programId): void;

    /**
     * @param int $userId
     * @return mixed
     * @throws RecordNotFoundException
     * @throws DatastoreErrorException
     */
    public function getCollaboratorFromUserId(int $userId);
}