<?php

namespace Siren\Conversions\Core\Events;

use Siren\Vendor\PHPNomad\Framework\Abstracts\FieldResolverRegistryInitiatedEvent;

class ConversionResolverRegistryInitiated extends FieldResolverRegistryInitiatedEvent
{
    /**
     * @inheritDoc
     */
    public static function getId(): string
    {
        return 'conversion_resolver_registry_initiated';
    }
}
