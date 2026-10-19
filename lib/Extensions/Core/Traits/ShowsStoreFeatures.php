<?php

namespace Siren\Extensions\Core\Traits;

use Siren\Extensions\Core\Enums\StoreFeature;
use Siren\Extensions\Core\Interfaces\StoreFeatureGate;

/**
 * Registers a store feature only when the store shows it
 * ({@see StoreFeatureGate}). For extensions, which hold the container.
 *
 * @property \Siren\Vendor\PHPNomad\Di\Interfaces\InstanceProvider $container
 */
trait ShowsStoreFeatures
{
    /**
     * @param callable(): void $register
     */
    protected function whenShown(StoreFeature $feature, callable $register): void
    {
        if ($this->container->get(StoreFeatureGate::class)->shows($feature)) {
            $register();
        }
    }
}
