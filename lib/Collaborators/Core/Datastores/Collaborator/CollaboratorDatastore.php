<?php

namespace Siren\Collaborators\Core\Datastores\Collaborator;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DuplicateEntryException;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\JunctionContextProvider;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\JunctionHandler;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreCountDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastorePrimaryKeyDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreWhereDecorator;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastoreHandler;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorJunctionContextProvider;
use Siren\Collaborators\Core\Datastores\Junction\CollaboratorsProgramsJunctionDataHandler;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore as BaseCollaboratorDatastore;
use Siren\Collaborators\Core\Events\CollaboratorDeleted;
use Siren\Collaborators\Core\Interfaces\CollaboratorsProgramsDatastore;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Distributions\Core\Interfaces\CollaboratorsDistributorsDatastore;
use Siren\Mappings\Core\Datastores\Mapping\Interfaces\MappingDatastore;

class CollaboratorDatastore implements BaseCollaboratorDatastore
{
    use WithDatastoreDecorator;
    use WithDatastoreWhereDecorator;
    use WithDatastoreCountDecorator;
    use WithDatastorePrimaryKeyDecorator;

    protected Datastore $datastoreHandler;
    protected JunctionHandler $junctionHandler;
    protected JunctionContextProvider $contextProvider;
    protected MappingDatastore $mappingDatastore;
    protected CollaboratorsProgramsDatastore $collaboratorsPrograms;
    protected CollaboratorsDistributorsDatastore $collaboratorsDistributors;
    protected EventStrategy $events;

    public function __construct(
        CollaboratorDatastoreHandler           $datastoreHandler,
        CollaboratorsProgramsJunctionDataHandler $junctionHandler,
        CollaboratorJunctionContextProvider    $contextProvider,
        MappingDatastore $mappings,
        CollaboratorsProgramsDatastore $collaboratorsPrograms,
        CollaboratorsDistributorsDatastore $collaboratorsDistributors,
        EventStrategy $events
    )
    {
        $this->mappingDatastore = $mappings;
        $this->datastoreHandler = $datastoreHandler;
        $this->junctionHandler = $junctionHandler;
        $this->contextProvider = $contextProvider;
        $this->collaboratorsPrograms = $collaboratorsPrograms;
        $this->collaboratorsDistributors = $collaboratorsDistributors;
        $this->events = $events;
    }

    /**
     * Deletes a collaborator and its junction table entries.
     *
     * Removes program and distributor associations before deleting
     * the collaborator to satisfy foreign key constraints.
     *
     * @param int $id The collaborator ID to delete.
     * @return void
     * @throws DatastoreErrorException
     */
    public function delete($id): void
    {
        $this->collaboratorsPrograms->deleteWhere([
            ['column' => 'collaboratorId', 'operator' => '=', 'value' => $id]
        ]);

        $this->collaboratorsDistributors->deleteWhere([
            ['column' => 'collaboratorId', 'operator' => '=', 'value' => $id]
        ]);

        $this->datastoreHandler->delete($id);

        // Broadcast post-delete so other domains (Plus collaborator groups, etc.)
        // can clean up data they own that references this collaborator without
        // coupling this datastore to them.
        $this->events->broadcast(new CollaboratorDeleted((int) $id));
    }

    /**
     * Gets the specified collaborator by their email address.
     *
     * @param string $email
     * @return Collaborator
     * @throws RecordNotFoundException|DatastoreErrorException
     */
    public function getByEmail(string $email): Collaborator
    {
        /** @var Collaborator $result */
        $result = $this->datastoreHandler->findBy('email', $email);

        return $result;
    }

    /**
     * Gets all the collaborators in a specific group.
     *
     * @param int $programId
     * @param int $limit
     * @param int $offset
     * @return Collaborator[]
     * @throws DatastoreErrorException
     */
    public function getCollaboratorsInProgram(int $programId, int $limit = 10, int $offset = 0): array
    {
        return $this->junctionHandler->getModelsFromResource($this->contextProvider->getResource(), $programId, $limit, $offset);
    }

    /**
     * Adds the specified collaborator to the specified group.
     *
     * @param int $collaboratorId
     * @param int $programId
     * @return void
     * @throws DuplicateEntryException
     * @throws DatastoreErrorException
     */
    public function addCollaboratorToProgram(int $collaboratorId, int $programId): void
    {
        $this->junctionHandler->bind($this->contextProvider->getResource(), $collaboratorId, $programId);
    }

    /**
     * Removes the specified collaborator from the specified group.
     *
     * @param int $collaboratorId
     * @param int $programId
     * @return void
     * @throws DatastoreErrorException
     */
    public function removeCollaboratorFromProgram(int $collaboratorId, int $programId): void
    {
        $this->junctionHandler->unbind($this->contextProvider->getResource(), $collaboratorId, $programId);
    }

    /**
     * @param int $userId
     * @return mixed|\Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel
     * @throws DatastoreErrorException
     * @throws RecordNotFoundException
     */
    public function getCollaboratorFromUserId(int $userId)
    {
        $mapping = $this->mappingDatastore->getByExternalId($userId, 'user','collaborator');

        return $this->find($mapping->getLocalId());
    }
}
