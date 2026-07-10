<?php

namespace Siren\Opportunities\Core\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Opportunities\Core\Events\OpportunityResolverRegistryInitiated;
use Siren\Opportunities\Core\Models\Opportunity;

/**
 * Registers the core Opportunity field resolvers. JSON-output strategies for these fields are
 * declared separately in {@see \Siren\Opportunities\Core\Listeners\RegisterOpportunityFieldStrategies}.
 */
class RegisterCoreOpportunityResolvers implements CanHandle
{
    public function handle(Event $event): void
    {
        if (!$event instanceof OpportunityResolverRegistryInitiated) {
            return;
        }

        $event->addResolver('id', fn(Opportunity $opportunity) => $opportunity->getId());
        $event->addResolver('status', fn(Opportunity $opportunity) => $opportunity->getStatus());
        $event->addResolver('lastTriggered', fn(Opportunity $opportunity) => $opportunity->getLastTriggered());
        $event->addResolver('createdDate', fn(Opportunity $opportunity) => $opportunity->getCreatedDate());
        $event->addResolver('modifiedDate', fn(Opportunity $opportunity) => $opportunity->getModifiedDate());

        // `displayLabel` is intentionally NOT registered here. A customer's human label is an
        // integration-layer concern (the PII lives there, not in Siren), so each integration
        // registers its own `displayLabel` resolver — e.g.
        // {@see \Siren\WordPress\Integration\Listeners\RegisterWordPressOpportunityResolvers}.
        // Core registering a fallback here would, depending on listener order, overwrite the
        // integration's resolution; clients fall back to "Customer #<id>" when the field is absent.
    }
}
