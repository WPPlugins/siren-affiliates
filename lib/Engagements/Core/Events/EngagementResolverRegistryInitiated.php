<?php

namespace Siren\Engagements\Core\Events;

use Siren\Vendor\PHPNomad\Framework\Abstracts\FieldResolverRegistryInitiatedEvent;

class EngagementResolverRegistryInitiated extends FieldResolverRegistryInitiatedEvent
{
    public static function getId(): string
    {
        return 'engagement_resolver_registry_initiated';
    }
}
