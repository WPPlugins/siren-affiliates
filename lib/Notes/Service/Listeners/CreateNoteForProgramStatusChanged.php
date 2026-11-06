<?php

namespace Siren\Notes\Service\Listeners;

use Throwable;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Notes\Core\Services\NoteCreateService;
use Siren\Programs\Core\Events\ProgramStatusChanged;

/**
 * Creates a note when a program's status is changed via a REST action.
 *
 * Listens to the domain event raised after a program status write succeeds.
 *
 * @see \Siren\Programs\Core\Events\ProgramStatusChanged
 * @see \Siren\Notes\Core\Services\NoteCreateService::createNote()
 */
class CreateNoteForProgramStatusChanged implements CanHandle
{
    public function __construct(
        protected NoteCreateService $noteCreateService,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * Handles a successful program status change.
     *
     * @param Event $event
     * @return void
     */
    public function handle(Event $event): void
    {
        if (!$event instanceof ProgramStatusChanged) {
            return;
        }

        $this->createNoteForProgram($event->getProgramId());
    }

    /**
     * Creates a note for a single program status change.
     *
     * @param int $programId The program that changed status.
     * @return void
     */
    protected function createNoteForProgram(int $programId): void
    {
        $sources = [
            ['sourceId' => $programId, 'sourceType' => 'program'],
        ];

        try {
            $this->noteCreateService->createNote(
                'program_status_changed',
                'program',
                $programId,
                $sources
            );
        } catch (Throwable $e) {
            $this->logger->error($e->getMessage(), ['exception' => $e]);
        }
    }
}
