<?php

namespace Siren\Collaborators\Core\Services;

use Siren\Collaborators\Core\Interfaces\CollaboratorAccountLinks;
use Siren\Collaborators\Core\Models\Collaborator;

/**
 * A platform with no account screens of its own. The approved email goes
 * out without a link.
 */
final class NoCollaboratorAccountLinks implements CollaboratorAccountLinks
{
    public function setupUrl(Collaborator $collaborator): ?string
    {
        return null;
    }

    public function signInUrl(): ?string
    {
        return null;
    }
}
