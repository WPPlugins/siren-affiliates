<?php

namespace Siren\Distributions\Core\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasCounts;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasWhere;

interface CollaboratorsDistributorsDatastore extends Datastore, DatastoreHasWhere, DatastoreHasCounts
{
    /**
     * @param int $collaboratorId
     * @param int $distributorId
     * @return void
     * @throws RecordNotFoundException
     * @throws DatastoreErrorException
     */
    public function bind(int $collaboratorId, int $distributorId): void;

    /**
     * @param int $collaboratorId
     * @param int ...$distributorIds
     * @return void
     * @throws RecordNotFoundException
     * @throws DatastoreErrorException
     */
    public function bindManyDistributorIds(int $collaboratorId, int ...$distributorIds): void;

    /**
     * @param int $distributorId
     * @param int ...$collaboratorIds
     * @return void
     * @throws RecordNotFoundException
     * @throws DatastoreErrorException
     */
    public function bindManyCollaboratorIds(int $distributorId, int ...$collaboratorIds): void;
}
