<?php

namespace Siren\StoreRecords\Service\Services;

use Siren\Properties\Core\Interfaces\PropertyContextProvider;
use Siren\StoreRecords\Core\Interfaces\ReachableProperties;

/**
 * The member's reachable Properties, as the request's auth set them on the
 * Property context: null for org-wide access, otherwise the Properties their
 * membership names.
 */
class PropertyContextReachability implements ReachableProperties
{
    public function __construct(protected PropertyContextProvider $properties)
    {
    }

    public function getReachablePropertyIds(): ?array
    {
        $ids = $this->properties->getAccessiblePropertyIds();

        return $ids === null ? null : array_values(array_map('intval', $ids));
    }
}
