<?php

namespace Siren\Programs\Core\Datastores\Program;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\JunctionContextProvider;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\JunctionHandler;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreCountDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastorePrimaryKeyDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreWhereDecorator;
use Siren\Collaborators\Core\Interfaces\CollaboratorsProgramsDatastore;
use Siren\Programs\Core\Datastores\Program\Interfaces\ProgramDatastoreHandler;
use Siren\Programs\Core\Datastores\Program\Interfaces\ProgramDatastore as BaseProgramDatastore;
use Siren\Programs\Core\Datastores\Program\Interfaces\ProgramJunctionContextProvider;
use Siren\Collaborators\Core\Datastores\Junction\CollaboratorsProgramsJunctionDataHandler;

class ProgramDatastore implements BaseProgramDatastore
{
    use WithDatastoreDecorator;
    use WithDatastoreWhereDecorator;
    use WithDatastoreCountDecorator;
    use WithDatastorePrimaryKeyDecorator;

    protected Datastore $datastoreHandler;
    protected JunctionHandler $junctionHandler;
    protected JunctionContextProvider $contextProvider;
    protected CollaboratorsProgramsDatastore $collaboratorsPrograms;

    public function __construct(
        ProgramDatastoreHandler        $datastoreHandler,
        CollaboratorsProgramsJunctionDataHandler   $junctionHandler,
        ProgramJunctionContextProvider $contextProvider,
        CollaboratorsProgramsDatastore $collaboratorsPrograms
    )
    {
        $this->datastoreHandler = $datastoreHandler;
        $this->junctionHandler = $junctionHandler;
        $this->contextProvider = $contextProvider;
        $this->collaboratorsPrograms = $collaboratorsPrograms;
    }

    /**
     * Deletes a program and its junction table entries.
     *
     * Removes collaborator-program associations before deleting the program
     * to satisfy foreign key constraints on the junction table.
     *
     * @param int $id The program ID to delete.
     * @return void
     * @throws \Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException
     */
    public function delete($id): void
    {
        $this->collaboratorsPrograms->deleteWhere([
            ['column' => 'programId', 'operator' => '=', 'value' => $id]
        ]);

        $this->datastoreHandler->delete($id);
    }

    /**
     * @inheritDoc
     */
    public function getCollaboratorPrograms(int $collaboratorId, int $limit = 10, int $offset = 0): array
    {
        return $this->junctionHandler->getModelsFromResource($this->contextProvider->getResource(), $collaboratorId, $limit, $offset);
    }

    /**
     * @inheritDoc
     */
    public function getCollaboratorCount(int $programId): int
    {
        return $this->junctionHandler->getCountFromResource($this->contextProvider->getResource(), $programId);
    }
}
