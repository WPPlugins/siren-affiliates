<?php

namespace Siren\Collaborators\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;

/**
 * Fired just before a collaborator is deleted, so a domain whose rows point at
 * the collaborator through a foreign key, such as distributor memberships, can
 * remove them first. A listener that fails throws, and the collaborator stays.
 *
 * Rows that don't block the delete are cleaned up after it, on
 * {@see CollaboratorDeleted}.
 */
final class CollaboratorDeleting implements Event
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
        return 'collaborator_deleting';
    }
}
