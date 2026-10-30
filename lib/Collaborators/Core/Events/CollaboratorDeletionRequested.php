<?php

namespace Siren\Collaborators\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;

/**
 * Broadcast before anything is removed, when a collaborator is about to be
 * permanently deleted or erased.
 *
 * A domain that owns something the collaborator is still owed, such as a
 * payout that has not been paid, listens and throws
 * {@see \Siren\Collaborators\Core\Exceptions\CollaboratorDeletionRefusedException}
 * with a message that says what to do first. Nothing has changed yet, so the
 * refusal leaves the collaborator exactly as they were.
 */
final class CollaboratorDeletionRequested implements Event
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
        return 'collaborator_deletion_requested';
    }
}
