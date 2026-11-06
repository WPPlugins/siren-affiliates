<?php

namespace Siren\Collaborators\Core\Services;

use Siren\Collaborators\Core\Interfaces\CollaboratorAccountCheck;

/**
 * The check for a platform that binds none: nobody has an account yet.
 */
final class NoCollaboratorAccountCheck implements CollaboratorAccountCheck
{
    public function hasAccount(int $collaboratorId): bool
    {
        return false;
    }
}
