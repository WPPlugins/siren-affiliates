<?php

namespace Siren\Notes\Core\Events;

use Siren\Vendor\PHPNomad\Framework\Abstracts\FieldResolverRegistryInitiatedEvent;

/**
 * Fired when the note field resolver registry is being initialized.
 *
 * Listeners use addResolver() to register field resolvers for note display.
 *
 * @see FieldResolverRegistryInitiatedEvent::addResolver()
 */
class NoteResolverRegistryInitiated extends FieldResolverRegistryInitiatedEvent
{
    public static function getId(): string
    {
        return 'note_resolver_registry_initiated';
    }
}
