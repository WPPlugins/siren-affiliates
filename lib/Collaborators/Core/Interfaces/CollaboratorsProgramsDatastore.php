<?php

namespace Siren\Collaborators\Core\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasCounts;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasWhere;

interface CollaboratorsProgramsDatastore extends Datastore, DatastoreHasWhere, DatastoreHasCounts
{
    /**
     * @param int $collaboratorId
     * @param int $programId
     * @return void
     * @throws RecordNotFoundException
     * @throws DatastoreErrorException
     */
    public function bind(int $collaboratorId, int $programId): void;

    /**
     * @param int $collaboratorId
     * @param int ...$programIds
     * @return void
     * @throws RecordNotFoundException
     * @throws DatastoreErrorException
     */
    public function bindManyProgramIds(int $collaboratorId, int ...$programIds): void;

    /**
     * @param int $programId
     * @param int ...$collaboratorIds
     * @return void
     * @throws RecordNotFoundException
     * @throws DatastoreErrorException
     */
    public function bindManyCollaboratorIds(int $programId, int ...$collaboratorIds): void;

    /**
     * Removes the collaborators from the program together. A collaborator who
     * is not in it is skipped. Each pair removed raises RecordDeleted, as a
     * delete of one row does.
     *
     * @param int $programId
     * @param int ...$collaboratorIds
     * @return void
     * @throws DatastoreErrorException
     */
    public function unbindManyCollaboratorIds(int $programId, int ...$collaboratorIds): void;

    /**
     * The ids of the collaborators in the program, read without loading a
     * model for each.
     *
     * @param int $programId
     * @return list<int>
     * @throws DatastoreErrorException
     */
    public function collaboratorIdsOfProgram(int $programId): array;
}