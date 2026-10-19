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

    /**
     * @param int $id The educator's user id on the platform.
     * @param Collaborator|null $collaboratorId The collaborator the educator is, when known.
     * @param string $userType The mapping type the id is linked under, as for
     *        {@see Student::getUserType()}.
     */
    public function __construct(int $id, ?Collaborator $collaboratorId = null, protected string $userType = 'user')
    {
        $this->id = $id;
        $this->collaborator = $collaboratorId;
    }

    public function getCollaborator(): ?Collaborator
    {
        return $this->collaborator;
    }

    /**
     * The mapping type the educator's id is linked under.
     */
    public function getUserType(): string
    {
        return $this->userType;
    }
}
