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
     * @return int The rows this call wrote. 0 means it wrote none: every collaborator was in the program already, or another write put them there first.
     * @throws RecordNotFoundException
     * @throws DatastoreErrorException
     */
    public function bindManyCollaboratorIds(int $programId, int ...$collaboratorIds): int;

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

    /**
     * Which of these collaborators are in the program, read for a change
     * about to be made to them, in one read.
     *
     * A read through where() or andWhere() on a site that reads its records
     * from Siren Cloud answers with nothing when Cloud does not answer,
     * refuses, or the site has no working connection, so a page never fails.
     * This read throws in each of those cases instead, as the remote
     * handlers' own read before a delete does, so a removal that finds no
     * one has really found no one. A database handler reads its table, as
     * andWhere() does, scoped to the caller's organization.
     *
     * @param list<int> $collaboratorIds
     * @return list<int> The collaborators in the program, each once, in the order given.
     * @throws DatastoreErrorException When the read cannot be made.
     */
    public function collaboratorIdsInProgramForWrite(int $programId, array $collaboratorIds): array;
}