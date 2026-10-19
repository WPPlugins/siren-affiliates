<?php

namespace Siren\Collaborators\Service\Senders;

use Siren\Collaborators\Core\Interfaces\CollaboratorInviteSender;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Collaborators\Core\Models\InviteOutcome;

/**
 * The default sender: says plainly that this platform has none.
 *
 * Every platform binding overrides this. Leaving it in place is what makes a
 * missing binding visible — the alternative, which is what the SaaS did, is a
 * success message for an email nobody sent.
 */
class UnavailableCollaboratorInviteSender implements CollaboratorInviteSender
{
    public function send(Collaborator $collaborator): InviteOutcome
    {
        return InviteOutcome::failed('No signup email sender is configured for this platform.');
    }
}
