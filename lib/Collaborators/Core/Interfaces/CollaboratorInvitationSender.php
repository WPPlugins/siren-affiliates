<?php

namespace Siren\Collaborators\Core\Interfaces;

use Siren\Collaborators\Core\Models\CollaboratorInvitation;
use Siren\Collaborators\Core\Models\InviteOutcome;

/**
 * Emails one invitation: a real invitation, written for someone being
 * invited, with a link to the page where they accept.
 *
 * The page and the mail transport belong to the platform. Siren Cloud has
 * both. A platform with no invitation page binds a sender that says so
 * ({@see isAvailable()}), and the invite route refuses before anything is
 * queued.
 *
 * Implementations never throw. Whatever happens comes back as an
 * {@see InviteOutcome}.
 */
interface CollaboratorInvitationSender
{
    /**
     * Whether this platform can send invitations at all.
     */
    public function isAvailable(): bool;

    /**
     * @param string $token The signed invitation the link carries.
     * @param string $idempotencyKey Names this one email, so a transport that dedupes sends it once across tries.
     */
    public function send(CollaboratorInvitation $invitation, string $token, string $idempotencyKey): InviteOutcome;
}
