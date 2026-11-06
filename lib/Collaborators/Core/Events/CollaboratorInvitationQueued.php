<?php

namespace Siren\Collaborators\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Collaborators\Core\Models\CollaboratorInvitation;

/**
 * A merchant invited someone to join as a collaborator, and the invitation
 * is on its way. It may wait until the merchant confirms their email.
 *
 * `$collaboratorId` names the collaborator record the invitation is for,
 * when one exists before the person accepts. Zero when none does.
 *
 * @see \Siren\Collaborators\Service\Services\CollaboratorInvitations::queue()
 */
final class CollaboratorInvitationQueued implements Event
{
    public function __construct(
        public readonly CollaboratorInvitation $invitation,
        public readonly int $collaboratorId = 0
    ) {
    }

    public static function getId(): string
    {
        return 'collaborator_invitation_queued';
    }
}
