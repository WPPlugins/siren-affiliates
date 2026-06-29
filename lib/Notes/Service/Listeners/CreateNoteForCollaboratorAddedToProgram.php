<?php

namespace Siren\Notes\Service\Listeners;

use Throwable;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Collaborators\Core\Events\CollaboratorAddedToProgram;
use Siren\Notes\Core\Services\NoteCreateService;

/**
 * Creates a note when a collaborator is added to a program.
 *
 * Captures both the collaborator and the program as note sources so the note
 * appears in each entity's timeline.
 *
 * @see \Siren\Collaborators\Core\Events\CollaboratorAddedToProgram
 * @see \Siren\Notes\Core\Services\NoteCreateService::createNote()
 */
class CreateNoteForCollaboratorAddedToProgram implements CanHandle
{
    public function __construct(
        protected NoteCreateService $noteCreateService,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * Handles the CollaboratorAddedToProgram event by creating a note with collaborator and program sources.
     *
     * @param CollaboratorAddedToProgram $event
     * @return void
     */
    public function handle(Event $event): void
    {
        $collaboratorId = $event->getCollaboratorId();
        $programId = $event->getProgramId();

        $sources = [
            ['sourceId' => $collaboratorId, 'sourceType' => 'collaborator'],
            ['sourceId' => $programId, 'sourceType' => 'program'],
        ];

        try {
            $this->noteCreateService->createNote(
                'collaborator_added_to_program',
                'collaborator',
                $collaboratorId,
                $sources
            );
        } catch (Throwable $e) {
            $this->logger->error($e->getMessage(), ['exception' => $e]);
        }
    }
}
