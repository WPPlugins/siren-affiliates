<?php

namespace Siren\LMS\Core\Models;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\HasSingleIntIdentity;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithSingleIntIdentity;
use Siren\Collaborators\Core\Models\Collaborator;

class Educator implements DataModel, HasSingleIntIdentity
{
    use WithSingleIntIdentity;

    protected ?Collaborator $collaborator;

    public function __construct(int $id, ?Collaborator $collaboratorId = null)
    {
        $this->id = $id;
        $this->collaborator = $collaboratorId;
    }

    public function getCollaborator(): ?Collaborator
    {
        return $this->collaborator;
    }
}