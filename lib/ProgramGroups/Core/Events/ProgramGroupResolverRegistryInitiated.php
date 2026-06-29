<?php

namespace Siren\ProgramGroups\Core\Events;

use Siren\Vendor\PHPNomad\Framework\Abstracts\FieldResolverRegistryInitiatedEvent;

class ProgramGroupResolverRegistryInitiated extends FieldResolverRegistryInitiatedEvent
{
    /**
     * @inheritDoc
     */
    public static function getId(): string
    {
        return 'program_group_resolver_registry_initiated';
    }
}
