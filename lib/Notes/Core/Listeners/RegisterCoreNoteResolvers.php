<?php

namespace Siren\Notes\Core\Listeners;

use Siren\Vendor\PHPNomad\Database\Services\DateFormatterService;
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
    protected DateFormatterService $dateFormatterService;

    public function __construct(DateFormatterService $dateFormatterService)
    {
        $this->dateFormatterService = $dateFormatterService;
    }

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
        $event->addResolver('dateCreated', fn(Note $note) => $this->dateFormatterService->getDateStringOrNull($note->getCreatedDate()));
    }
}
