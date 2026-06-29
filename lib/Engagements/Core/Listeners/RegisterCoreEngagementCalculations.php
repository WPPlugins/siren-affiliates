<?php

namespace Siren\Engagements\Core\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Engagements\Core\Calculations\FixedEngagementCalculation;
use Siren\Engagements\Core\Events\EngagementCalculationRegistryInitiated;

/**
 * Registers Core's first-party engagement calculations. Right now that's
 * only {@see FixedEngagementCalculation} — the default that wraps the
 * historical static-value behavior. Higher tiers (Plus, Pro) contribute
 * cascade/walk-strategy-flavored calculations via the same event.
 *
 * @implements CanHandle<EngagementCalculationRegistryInitiated>
 */
class RegisterCoreEngagementCalculations implements CanHandle
{
    public function handle(Event $event): void
    {
        if (!$event instanceof EngagementCalculationRegistryInitiated) {
            return;
        }

        $event->addCalculationStrategy(FixedEngagementCalculation::class);
    }
}
