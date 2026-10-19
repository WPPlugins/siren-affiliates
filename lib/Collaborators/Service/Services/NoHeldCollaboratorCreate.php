<?php

namespace Siren\Collaborators\Service\Services;

use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Collaborators\Core\Interfaces\HeldCollaboratorCreate;
use Siren\Collaborators\Core\Models\Collaborator;

/**
 * Every create makes a new collaborator. A platform with one store has
 * nobody to hold a record for.
 */
class NoHeldCollaboratorCreate implements HeldCollaboratorCreate
{
    public function holds(Request $request): bool
    {
        return false;
    }

    public function hold(Request $request): Collaborator
    {
        throw new \LogicException('This platform never holds a create.');
    }
}
