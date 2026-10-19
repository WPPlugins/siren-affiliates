<?php

namespace Siren\Extensions\Core\Interfaces;

use Siren\Extensions\Core\Enums\StoreFeature;

/**
 * Whether the store shows one of its Siren features.
 *
 * Code that registers a store feature asks this first. An edition shows
 * everything it ships ({@see \Siren\Extensions\Core\Services\ShippedStoreFeatures}).
 * The Siren Cloud connector answers from the organization's Siren Cloud plan,
 * because it ships every edition's features and no build tier gates them.
 */
interface StoreFeatureGate
{
    public function shows(StoreFeature $feature): bool;
}
