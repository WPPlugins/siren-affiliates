<?php

namespace Siren\Distributions\Core\Events;

use Siren\Vendor\PHPNomad\Framework\Abstracts\FieldResolverRegistryInitiatedEvent;

class DistributionResolverRegistryInitiated extends FieldResolverRegistryInitiatedEvent
{
    public static function getId(): string
    {
        return 'distribution_resolver_registry_initiated';
    }
}
