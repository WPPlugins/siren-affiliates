<?php

namespace Siren\Metrics\Core\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Metrics\Core\Events\DistributorEligibilityResolverRegistryInitiated;
use Siren\Metrics\Core\Services\DirectBindingDistributorEligibilityResolver;

/**
 * Registers the always-on Core eligibility resolver: direct
 * collaborator-to-distributor junction rows. Every Siren build ships
 * this.
 */
class RegisterCoreDistributorEligibilityResolvers implements CanHandle
{
    public function handle(Event $event): void
    {
        if (!$event instanceof DistributorEligibilityResolverRegistryInitiated) {
            return;
        }

        $event->addResolver(DirectBindingDistributorEligibilityResolver::class);
    }
}
