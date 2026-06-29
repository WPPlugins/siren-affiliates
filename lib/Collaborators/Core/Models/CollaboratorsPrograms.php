<?php

namespace Siren\Collaborators\Core\Models;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;

class CollaboratorsPrograms implements DataModel
{
    protected int $collaboratorId;
    protected int $programId;

    public function __construct(
        int $collaboratorId,
        int $programId
    )
    {
        $this->collaboratorId = $collaboratorId;
        $this->programId = $programId;
    }

    /**
     * @return int
     */
    public function getCollaboratorId(): int
    {
        return $this->collaboratorId;
    }

    /**
     * Returns the program ID associated with this collaborator-program relationship.
     *
     * @return int The program identifier.
     */
    public function getProgramId(): int
    {
        return $this->programId;
    }

    public function getIdentity(): array
    {
        return ['collaboratorId' => $this->collaboratorId, 'programId' => $this->programId];
    }
}