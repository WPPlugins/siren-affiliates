<?php

namespace Siren\Properties\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Notes\Core\Services\NoteCreateService;
use Siren\Properties\Core\Events\ProgramAddedToProperty;
use Throwable;

/**
 * Records a program joining a Property.
 *
 * Links the Property and the program, so the note shows in both feeds.
 *
 * @see \Siren\Properties\Core\Events\ProgramAddedToProperty
 * @see \Siren\Notes\Core\Services\NoteCreateService::createNote()
 * @implements CanHandle<ProgramAddedToProperty>
 */
class CreateNoteForProgramAddedToProperty implements CanHandle
{
    public function __construct(
        protected NoteCreateService $noteCreateService,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * @param ProgramAddedToProperty $event
     */
    public function handle(Event $event): void
    {
        try {
            $this->noteCreateService->createNote(
                RegisterPropertyActivityNoteBlueprints::PROGRAM_ADDED,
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
