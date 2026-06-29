<?php

namespace Siren\Programs\Core\Datastores\Program\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasCounts;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasPrimaryKey;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasWhere;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Programs\Core\Models\Program;

interface ProgramDatastore extends Datastore, DatastoreHasWhere, DatastoreHasCounts, DatastoreHasPrimaryKey
{
    /**
     * Gets all the collaborators in a specific group.
     *
     * @param int $collaboratorId
     * @param int $limit
     * @param int $offset
     * @return Program[]
     * @throws DatastoreErrorException
     */
    public function getCollaboratorPrograms(int $collaboratorId, int $limit = 10, int $offset = 0): array;

    /**
     * Gets the estimated count of collaborators
     *
     * @return int $programId
     * @throws DatastoreErrorException
     */
    public function getCollaboratorCount(int $programId): int;
}