<?php

namespace Siren\Properties\Core\Services;

use Siren\Properties\Core\Interfaces\StoreCollaborators;

/**
 * The answer on a platform that runs one store: every collaborator is its own.
 */
class EveryCollaboratorIsTheStores implements StoreCollaborators
{
    public function belongsToCurrentStore(int $collaboratorId): bool
    {
        return true;
    }
}
