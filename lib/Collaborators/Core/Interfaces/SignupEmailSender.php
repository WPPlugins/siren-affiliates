<?php

namespace Siren\Collaborators\Core\Interfaces;

use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Collaborators\Core\Models\InviteOutcome;

/**
 * Sends the email the "Send Signup Email" bulk action sends one collaborator.
 *
 * That is the platform's invitation ({@see CollaboratorInviteSender}).
 *
 * Implementations never throw. Whatever happens comes back as an
 * {@see InviteOutcome}, which the bulk action reports.
 */
interface SignupEmailSender
{
    public function send(Collaborator $collaborator): InviteOutcome;
}
