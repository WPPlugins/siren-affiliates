<?php

namespace Siren\Extensions\Core\Services;

use Siren\Extensions\Core\Enums\StoreFeature;
use Siren\Extensions\Core\Interfaces\StoreFeatureGate;

/**
 * An edition shows every store feature it ships. Its build already left out
 * the features its tier does not sell.
 */
final class ShippedStoreFeatures implements StoreFeatureGate
{
    public function shows(StoreFeature $feature): bool
    {
        return true;
    }
}
