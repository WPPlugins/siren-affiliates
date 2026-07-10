<?php

namespace Siren\Opportunities\Core\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Fields\Core\Events\FieldStrategyRegistryInitiated;
use Siren\Fields\Core\Strategies\TemporalStrategy;

/**
 * Declares JSON-output strategies for Opportunity response fields. Registered against
 * {@see FieldStrategyRegistryInitiated} so declarations only load when the strategy
 * registry is actually touched.
 */
class RegisterOpportunityFieldStrategies implements CanHandle
{
    public function handle(Event $event): void
    {
        if (!$event instanceof FieldStrategyRegistryInitiated) {
            return;
        }

        $event->add('lastTriggered', TemporalStrategy::class);
        $event->add('createdDate', TemporalStrategy::class);
        $event->add('modifiedDate', TemporalStrategy::class);
    }
}
