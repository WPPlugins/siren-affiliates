<?php

namespace Siren\Properties\Service\Services;

use Siren\Properties\Core\Interfaces\PropertyContextProvider;
use Siren\Properties\Core\Interfaces\StoreCollaborators;
use Siren\Properties\Core\Services\ConnectedSiteOwnership;

/**
 * Siren Cloud's answer: when a connected store's request is running, which
 * sets the request's write Property, a collaborator is the store's only when
 * associated with it ({@see ConnectedSiteOwnership}). Work no store started,
 * such as a dashboard action, acts for the whole organization.
 *
 * A lookup that fails counts as not the store's, so nothing is spent on a
 * guess.
 */
class ConnectedStoreCollaborators implements StoreCollaborators
{
    public function __construct(
        protected PropertyContextProvider $properties,
        protected ConnectedSiteOwnership $ownership,
    ) {
    }

    public function belongsToCurrentStore(int $collaboratorId): bool
    {
        $propertyId = $this->properties->getWritePropertyId();

        if ($propertyId === null) {
            return true;
        }

        try {
            return $this->ownership->ownsCollaborator($propertyId, $collaboratorId);
        } catch (\Throwable $e) {
            return false;
        }
    }
}
