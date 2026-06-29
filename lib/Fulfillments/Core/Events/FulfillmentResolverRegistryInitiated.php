<?php

namespace Siren\Fulfillments\Core\Events;

use Siren\Vendor\PHPNomad\Framework\Abstracts\FieldResolverRegistryInitiatedEvent;

class FulfillmentResolverRegistryInitiated extends FieldResolverRegistryInitiatedEvent
{
    public static function getId(): string
    {
        return 'fulfillment_resolver_registry_initiated';
    }
}
