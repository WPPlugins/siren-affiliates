<?php

namespace Siren\WordPress\Core\Services;

use Siren\WordPress\Core\Interfaces\CollaboratorRolePolicy;

/**
 * Every collaborator mapped to an account holds the collaborator role, as
 * every edition did before the buyer path.
 */
final class EveryCollaboratorHoldsRole implements CollaboratorRolePolicy
{
    public function mayHoldRole(int $collaboratorId): bool
    {
        return true;
    }
}
