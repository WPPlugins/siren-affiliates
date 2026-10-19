<?php

namespace Siren\Users\Service\Senders;

use Siren\Collaborators\Core\Models\InviteOutcome;
use Siren\Users\Core\Interfaces\CollaboratorAddressLinkSender;

/**
 * The default sender: says plainly that this platform has none, so a missing
 * binding shows up as a failed send instead of a link nobody received.
 */
class UnavailableCollaboratorAddressLinkSender implements CollaboratorAddressLinkSender
{
    public function send(string $address, string $token): InviteOutcome
    {
        return InviteOutcome::failed('No email sender is configured for this platform.');
    }
}
