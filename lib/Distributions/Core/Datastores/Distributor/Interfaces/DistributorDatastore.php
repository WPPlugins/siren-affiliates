<?php

namespace Siren\Distributions\Core\Datastores\Distributor\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasCounts;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasPrimaryKey;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasWhere;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Distributions\Core\Models\Distributor;
use Siren\Distributions\Core\Models\Distribution;

interface DistributorDatastore extends Datastore, DatastoreHasWhere, DatastoreHasCounts, DatastoreHasPrimaryKey
{
    /**
     * Gets all the collaborators in a specific group.
     *
     * @param int $collaboratorId
     * @param int $limit
     * @param int $offset
     * @return Distributor[]
     * @throws DatastoreErrorException
     */
    public function getCollaboratorDistributors(int $collaboratorId, int $limit = 10, int $offset = 0): array;

    /**
     * Gets the estimated count of collaborators
     *
     * @return int $distributorId
     * @throws DatastoreErrorException
     */
    public function getCollaboratorCount(int $distributorId): int;
}
