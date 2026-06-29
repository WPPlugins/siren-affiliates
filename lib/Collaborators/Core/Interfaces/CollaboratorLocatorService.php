<?php

namespace Siren\Collaborators\Core\Interfaces;

use Siren\Collaborators\Core\Models\Collaborator;

interface CollaboratorLocatorService
{
    /**
     * Locates the specified opportunity using the specified list of locators.
     *
     * @param CollaboratorLocator[] $locators
     * @return Collaborator|null
     */
    public function locateUsing(...$locators): ?Collaborator;
}