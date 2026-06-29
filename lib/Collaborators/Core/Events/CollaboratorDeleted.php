<?php

namespace Siren\Collaborators\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;

/**
 * Fired after a collaborator is deleted from the system. Other domains
 * subscribe to this to clean up data they own that references the deleted
 * collaborator (group memberships, etc.) without coupling the Collaborator
 * datastore to those domains directly.
 */
final class CollaboratorDeleted implements Event
{
    public function __construct(
        protected readonly int $collaboratorId
    ) {}

    public function getCollaboratorId(): int
    {
        return $this->collaboratorId;
    }

    public static function getId(): string
    {
        return 'collaborator_deleted';
    }
}
