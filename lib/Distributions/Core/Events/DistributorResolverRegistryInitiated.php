<?php

namespace Siren\Distributions\Core\Events;

use Siren\Vendor\PHPNomad\Framework\Abstracts\FieldResolverRegistryInitiatedEvent;

class DistributorResolverRegistryInitiated extends FieldResolverRegistryInitiatedEvent
{
    public static function getId(): string
    {
        return 'distributor_resolver_registry_initiated';
    }
}
