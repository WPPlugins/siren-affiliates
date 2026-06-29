<?php

namespace Siren\Collaborators\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Collaborators\Core\Models\Collaborator;

class CollaboratorAccountReady implements Event
{
    protected Collaborator $collaborator;

    public function __construct(Collaborator $collaborator)
    {
        $this->collaborator = $collaborator;
    }

    /**
     * @return Collaborator
     */
    public function getCollaborator(): Collaborator
    {
        return $this->collaborator;
    }

    public static function getId(): string
    {
        return 'collaborator_account_ready';
    }
}