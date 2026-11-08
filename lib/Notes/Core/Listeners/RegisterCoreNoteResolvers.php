<?php

namespace Siren\Notes\Core\Listeners;

use DateTimeInterface;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Notes\Core\Events\NoteResolverRegistryInitiated;
use Siren\Notes\Core\Models\Note;

/**
 * Registers core field resolvers for Note models.
 *
 * These resolvers map directly to Note model properties and require no external lookups.
 *
 * @see \Siren\Notes\Core\Events\NoteResolverRegistryInitiated
 */
class RegisterCoreNoteResolvers implements CanHandle
{
    /**
     * Registers field resolvers for core Note properties.
     *
     * @param NoteResolverRegistryInitiated $event
     * @return void
     */
    public function handle(Event $event): void
    {
        $event->addResolver('id', fn(Note $note) => $note->getId());
        $event->addResolver('content', fn(Note $note) => $note->getContent());
        $event->addResolver('creationSource', fn(Note $note) => $note->getCreationSource());
        $event->addResolver('creationSourceId', fn(Note $note) => $note->getCreationSourceId());
        // Dates carry their zone, as a sale's do, so a browser reads the same moment.
        $event->addResolver('dateCreated', fn(Note $note) => $note->getCreatedDate()->format(DateTimeInterface::ATOM));
        // What a member wrote by hand, and when they last changed it. Empty on every other note.
        $event->addResolver('body', fn(Note $note) => $note->getBody());
        $event->addResolver('editedDate', fn(Note $note) => $note->getEditedDate()?->format(DateTimeInterface::ATOM));
    }
}
