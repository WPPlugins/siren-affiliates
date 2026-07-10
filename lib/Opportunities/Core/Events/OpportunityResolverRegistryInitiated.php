<?php

namespace Siren\Opportunities\Core\Events;

use Siren\Vendor\PHPNomad\Framework\Abstracts\FieldResolverRegistryInitiatedEvent;

final class OpportunityResolverRegistryInitiated extends FieldResolverRegistryInitiatedEvent
{
    /**
     * @inheritDoc
     */
    public static function getId(): string
    {
        return 'opportunity_resolver_registry_initiated';
    }
}
