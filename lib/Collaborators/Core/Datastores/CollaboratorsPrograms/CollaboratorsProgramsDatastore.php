<?php

namespace Siren\Collaborators\Core\Datastores\CollaboratorsPrograms;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\JunctionContextProvider;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\JunctionHandler;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreCountDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreWhereDecorator;
use Siren\Collaborators\Core\Datastores\CollaboratorsPrograms\Interfaces\CollaboratorsProgramsDatastoreHandler;
use Siren\Collaborators\Core\Datastores\CollaboratorsPrograms\Interfaces\CollaboratorsProgramsJunctionContextProvider;
use Siren\Collaborators\Core\Datastores\Junction\CollaboratorsProgramsJunctionDataHandler;
use Siren\Collaborators\Core\Interfaces\CollaboratorsProgramsDatastore as BaseCollaboratorsProgramsDatastore;

class CollaboratorsProgramsDatastore implements BaseCollaboratorsProgramsDatastore
{
    use WithDatastoreDecorator;
    use WithDatastoreWhereDecorator;
    use WithDatastoreCountDecorator;

    protected CollaboratorsProgramsDatastoreHandler $datastoreHandler;
    protected JunctionHandler $junctionHandler;
    protected JunctionContextProvider $contextProvider;

    public function __construct(
        CollaboratorsProgramsDatastoreHandler      $datastoreHandler,
        CollaboratorsProgramsJunctionDataHandler     $junctionHandler,
        CollaboratorsProgramsJunctionContextProvider $contextProvider
    )
    {
        $this->datastoreHandler = $datastoreHandler;
        $this->junctionHandler = $junctionHandler;
        $this->contextProvider = $contextProvider;
    }

    public function bind(int $collaboratorId, int $programId): void
    {
        $this->datastoreHandler->bind($collaboratorId, $programId);
    }

    public function bindManyProgramIds(int $collaboratorId, int ...$programIds): void
    {
        $this->datastoreHandler->bindManyProgramIds($collaboratorId, ...$programIds);
    }

    public function bindManyCollaboratorIds(int $programId, int ...$collaboratorIds): int
    {
        return $this->datastoreHandler->bindManyCollaboratorIds($programId, ...$collaboratorIds);
    }

    public function unbindManyCollaboratorIds(int $programId, int ...$collaboratorIds): void
    {
        $this->datastoreHandler->unbindManyCollaboratorIds($programId, ...$collaboratorIds);
    }

    public function collaboratorIdsOfProgram(int $programId): array
    {
        return $this->datastoreHandler->collaboratorIdsOfProgram($programId);
    }

    /**
     * Hands the read to the handler.
     */
    public function collaboratorIdsInProgramForWrite(int $programId, array $collaboratorIds): array
    {
        return $this->datastoreHandler->collaboratorIdsInProgramForWrite($programId, $collaboratorIds);
    }
}