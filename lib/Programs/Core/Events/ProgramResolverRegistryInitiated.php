<?php

namespace Siren\Programs\Core\Events;

use Siren\Vendor\PHPNomad\Framework\Abstracts\FieldResolverRegistryInitiatedEvent;

class ProgramResolverRegistryInitiated extends FieldResolverRegistryInitiatedEvent
{
    /**
     * @inheritDoc
     */
    public static function getId(): string
    {
        return 'program_resolver_registry_initiated';
    }
}