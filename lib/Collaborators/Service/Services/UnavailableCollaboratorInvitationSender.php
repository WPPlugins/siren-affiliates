<?php

namespace Siren\Collaborators\Service\Services;

use Siren\Collaborators\Core\Interfaces\CollaboratorInvitationSender;
use Siren\Collaborators\Core\Models\CollaboratorInvitation;
use Siren\Collaborators\Core\Models\InviteOutcome;

/**
 * The default: this platform has no page where an invited person accepts,
 * so it sends no invitations. Siren Cloud binds its own sender.
 */
final class UnavailableCollaboratorInvitationSender implements CollaboratorInvitationSender
{
    public function isAvailable(): bool
    {
        return false;
    }

    public function send(CollaboratorInvitation $invitation, string $token, string $idempotencyKey): InviteOutcome
    {
        return InviteOutcome::skipped('Invitations are not available on this platform.');
    }
}
