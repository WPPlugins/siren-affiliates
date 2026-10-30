<?php

namespace Siren\Collaborators\Core\Interfaces;

use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Collaborators\Core\Models\InviteOutcome;

/**
 * Sends the email the "Send Signup Email" bulk action sends one collaborator.
 *
 * By default that is the platform's invitation
 * ({@see CollaboratorInviteSender}). Siren Cloud sends the approved email
 * instead, from the merchant's approved notification, so the merchant
 * writes it once for both.
 *
 * Implementations never throw. Whatever happens comes back as an
 * {@see InviteOutcome}, which the bulk action reports.
 */
interface SignupEmailSender
{
    public function send(Collaborator $collaborator): InviteOutcome;
}
