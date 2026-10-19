<?php

namespace Siren\Collaborators\Core\Datastores\Junction;

use Siren\Core\Core\Traits\WithExistenceCheckedJunctionHandler;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\JunctionHandler;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorJunctionContextProvider;
use Siren\Collaborators\Core\Datastores\CollaboratorsPrograms\Interfaces\CollaboratorsProgramsJunctionContextProvider;
use Siren\Programs\Core\Datastores\Program\Interfaces\ProgramJunctionContextProvider;

class CollaboratorsProgramsJunctionDataHandler implements JunctionHandler
{
    use WithExistenceCheckedJunctionHandler;

    public function __construct(
        CollaboratorJunctionContextProvider $leftProvider,
        ProgramJunctionContextProvider $rightProvider,
        CollaboratorsProgramsJunctionContextProvider $middleProvider
    )
    {
        $this->leftProvider = $leftProvider;
        $this->rightProvider = $rightProvider;
        $this->middleProvider = $middleProvider;
    }
}