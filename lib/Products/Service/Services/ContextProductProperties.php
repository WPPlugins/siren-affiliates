<?php

namespace Siren\Products\Service\Services;

use Siren\Products\Core\Interfaces\ProductPropertyScope;
use Siren\Properties\Core\Interfaces\PropertyContextProvider;

/**
 * Siren Cloud's product scope, read from the request's Property context.
 */
class ContextProductProperties implements ProductPropertyScope
{
    public function __construct(protected PropertyContextProvider $properties)
    {
    }

    public function accessiblePropertyIds(): ?array
    {
        $accessible = $this->properties->getAccessiblePropertyIds();

        return $accessible === null ? null : array_values(array_map('intval', $accessible));
    }

    public function writePropertyId(): ?int
    {
        return $this->properties->getWritePropertyId();
    }
}
