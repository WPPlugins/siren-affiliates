<?php

namespace Siren\WordPress\Core\Services;

use Siren\Collaborators\Core\Interfaces\CollaboratorAccountLinks;
use Siren\Collaborators\Core\Models\Collaborator;

/**
 * The approved email's links on WordPress. The setup link is the one the
 * account setup email has always carried, offered while the site lets people
 * register and the collaborator has no WordPress account. Otherwise the
 * email links the site's sign-in page.
 */
class WordPressCollaboratorAccountLinks implements CollaboratorAccountLinks
{
    public function __construct(protected WordPressCollaboratorService $collaborators)
    {
    }

    public function setupUrl(Collaborator $collaborator): ?string
    {
        return $this->collaborators->accountSetupUrl($collaborator);
    }

    public function signInUrl(): ?string
    {
        return wp_login_url();
    }
}
