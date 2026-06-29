<?php

namespace Siren\Fulfillments\Core\Events;

use Siren\Vendor\PHPNomad\Framework\Abstracts\FieldResolverRegistryInitiatedEvent;

class PayoutResolverRegistryInitiated extends FieldResolverRegistryInitiatedEvent
{
    public static function getId(): string
    {
        return 'payout_resolver_registry_initiated';
    }
}
