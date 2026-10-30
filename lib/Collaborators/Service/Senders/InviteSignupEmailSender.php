<?php

namespace Siren\Collaborators\Service\Senders;

use Siren\Collaborators\Core\Interfaces\CollaboratorInviteSender;
use Siren\Collaborators\Core\Interfaces\SignupEmailSender;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Collaborators\Core\Models\InviteOutcome;

/**
 * The signup email is the platform's invitation, as WordPress sends it.
 */
class InviteSignupEmailSender implements SignupEmailSender
{
    public function __construct(protected CollaboratorInviteSender $invites)
    {
    }

    public function send(Collaborator $collaborator): InviteOutcome
    {
        return $this->invites->send($collaborator);
    }
}
