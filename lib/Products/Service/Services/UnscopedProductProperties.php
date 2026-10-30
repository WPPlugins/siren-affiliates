<?php

namespace Siren\Products\Service\Services;

use Siren\Products\Core\Interfaces\ProductPropertyScope;

/**
 * A WordPress install's product scope: one store, so every product is
 * visible and no request is pinned to a Property.
 */
class UnscopedProductProperties implements ProductPropertyScope
{
    public function accessiblePropertyIds(): ?array
    {
        return null;
    }

    public function writePropertyId(): ?int
    {
        return null;
    }
}
