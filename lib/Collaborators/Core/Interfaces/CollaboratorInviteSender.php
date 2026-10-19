<?php

namespace Siren\Collaborators\Core\Interfaces;

use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Collaborators\Core\Models\InviteOutcome;

/**
 * Sends one collaborator the invitation to set up their account.
 *
 * Every platform Siren runs on answers this differently — WordPress mails a
 * registration link through wp_mail, the SaaS mails a sign-in link through the
 * engine — and a platform that has wired up no sender at all answers honestly
 * rather than quietly doing nothing. That last case is what shipped: the SaaS
 * had no sender, so the bulk action reported success and mailed nothing.
 *
 * Implementations never throw. Whatever happens comes back as an
 * {@see InviteOutcome} so the caller can report it.
 */
interface CollaboratorInviteSender
{
    public function send(Collaborator $collaborator): InviteOutcome;
}
