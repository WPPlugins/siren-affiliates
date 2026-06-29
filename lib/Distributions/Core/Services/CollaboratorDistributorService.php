<?php

namespace Siren\Distributions\Core\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DuplicateEntryException;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorJunctionContextProvider;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Distributions\Core\Datastores\Junction\CollaboratorsDistributorsJunctionDataHandler;

/**
 * Service for managing relationships between collaborators and distributors.
 *
 * This service handles the junction table operations that were previously
 * in the core CollaboratorDatastore but have been moved to the distributors
 * package to maintain proper architectural separation.
 */
class CollaboratorDistributorService
{
    protected CollaboratorsDistributorsJunctionDataHandler $junctionHandler;
    protected CollaboratorJunctionContextProvider $contextProvider;

    public function __construct(
        CollaboratorsDistributorsJunctionDataHandler $junctionHandler,
        CollaboratorJunctionContextProvider $contextProvider
    )
    {
        $this->junctionHandler = $junctionHandler;
        $this->contextProvider = $contextProvider;
    }

    /**
     * Gets all the collaborators in a specific distributor.
     *
     * @param int $distributorId
     * @param int $limit
     * @param int $offset
     * @return Collaborator[]
     * @throws DatastoreErrorException
     */
    public function getCollaboratorsInDistributor(int $distributorId, int $limit = 10, int $offset = 0): array
    {
        return $this->junctionHandler->getModelsFromResource($this->contextProvider->getResource(), $distributorId, $limit, $offset);
    }

    /**
     * Adds the specified collaborator to the specified distributor.
     *
     * @param int $collaboratorId
     * @param int $distributorId
     * @return void
     * @throws DuplicateEntryException
     * @throws DatastoreErrorException
     */
    public function addCollaboratorToDistributor(int $collaboratorId, int $distributorId): void
    {
        $this->junctionHandler->bind($this->contextProvider->getResource(), $collaboratorId, $distributorId);
    }

    /**
     * Removes the specified collaborator from the specified distributor.
     *
     * @param int $collaboratorId
     * @param int $distributorId
     * @return void
     * @throws DatastoreErrorException
     */
    public function removeCollaboratorFromDistributor(int $collaboratorId, int $distributorId): void
    {
        $this->junctionHandler->unbind($this->contextProvider->getResource(), $collaboratorId, $distributorId);
    }
}
