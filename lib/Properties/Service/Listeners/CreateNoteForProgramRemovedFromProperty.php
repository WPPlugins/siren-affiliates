<?php

namespace Siren\Properties\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Notes\Core\Services\NoteCreateService;
use Siren\Properties\Core\Events\ProgramRemovedFromProperty;
use Throwable;

/**
 * Records a program leaving a Property.
 *
 * Links the Property and the program, so the note shows in both feeds.
 *
 * @see \Siren\Properties\Core\Events\ProgramRemovedFromProperty
 * @see \Siren\Notes\Core\Services\NoteCreateService::createNote()
 * @implements CanHandle<ProgramRemovedFromProperty>
 */
class CreateNoteForProgramRemovedFromProperty implements CanHandle
{
    public function __construct(
        protected NoteCreateService $noteCreateService,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * @param ProgramRemovedFromProperty $event
     */
    public function handle(Event $event): void
    {
        try {
            $this->noteCreateService->createNote(
                RegisterPropertyActivityNoteBlueprints::PROGRAM_REMOVED,
                'property',
                $event->propertyId,
                [
                    ['sourceId' => $event->propertyId, 'sourceType' => 'property'],
                    ['sourceId' => $event->programId, 'sourceType' => 'program'],
                ]
            );
        } catch (Throwable $e) {
            $this->logger->error($e->getMessage(), ['exception' => $e]);
        }
    }
}
