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
}