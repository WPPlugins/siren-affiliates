<?php

namespace Siren\Engagements\Core\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Engagements\Core\Events\ProgramEligibilityResolverRegistryInitiated;
use Siren\Engagements\Core\Services\DirectBindingProgramEligibilityResolver;

/**
 * Registers the always-on Core eligibility resolver: direct
 * collaborator-to-program junction rows. Every Siren build ships this.
 */
class RegisterCoreProgramEligibilityResolvers implements CanHandle
{
    public function handle(Event $event): void
    {
        if (!$event instanceof ProgramEligibilityResolverRegistryInitiated) {
            return;
        }

        $event->addResolver(DirectBindingProgramEligibilityResolver::class);
    }
}
