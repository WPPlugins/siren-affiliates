<?php

namespace Siren\WordPress\Core\Services;

use Siren\Collaborators\Core\Interfaces\CollaboratorInviteSender;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Collaborators\Core\Models\InviteOutcome;

/**
 * WordPress's answer to "invite this collaborator": the account-setup email,
 * carrying a registration link with a signed collaborator token.
 *
 * @see \Siren\WordPress\Core\Services\WordPressCollaboratorService::sendInvite()
 */
class WordPressCollaboratorInviteSender implements CollaboratorInviteSender
{
    public function __construct(protected WordPressCollaboratorService $collaboratorService)
    {
    }

    public function send(Collaborator $collaborator): InviteOutcome
    {
        return $this->collaboratorService->sendInvite($collaborator);
    }
}
