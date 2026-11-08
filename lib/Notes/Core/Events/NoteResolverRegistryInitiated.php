<?php

namespace Siren\Notes\Core\Events;

use Siren\Vendor\PHPNomad\Framework\Abstracts\FieldResolverRegistryInitiatedEvent;
use Siren\Notes\Core\Support\NotePage;

/**
 * Fired when the note field resolver registry is being initialized.
 *
 * Listeners use addResolver() to register field resolvers for note display.
 *
 * @see FieldResolverRegistryInitiatedEvent::addResolver()
 */
class NoteResolverRegistryInitiated extends FieldResolverRegistryInitiatedEvent
{
    /**
     * The page of notes about to be shown. The caller sets it after the event
     * is broadcast, so the listeners can read what the notes link in one
     * batch instead of one note at a time.
     */
    public readonly NotePage $page;

    public function __construct(object $registry, ?NotePage $page = null)
    {
        parent::__construct($registry);

        $this->page = $page ?? new NotePage();
    }

    public static function getId(): string
    {
        return 'note_resolver_registry_initiated';
    }
}
