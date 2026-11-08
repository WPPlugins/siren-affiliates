<?php

namespace Siren\Notes\Service\Listeners;

use Throwable;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Collaborators\Core\Events\CollaboratorRemovedFromProgram;
use Siren\Notes\Core\Services\NoteCreateService;
use Siren\Notes\Service\Support\ActingMember;

/**
 * Creates a note when a collaborator is removed from a program.
 *
 * Captures both the collaborator and the program as note sources so the note
 * appears in each entity's timeline, and names the member who removed them,
 * or the system when no member did.
 *
 * @see \Siren\Collaborators\Core\Events\CollaboratorRemovedFromProgram
 * @see \Siren\Notes\Core\Services\NoteCreateService::createNote()
 */
class CreateNoteForCollaboratorRemovedFromProgram implements CanHandle
{
    public function __construct(
        protected NoteCreateService $noteCreateService,
        protected ActingMember $member,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * Handles the CollaboratorRemovedFromProgram event by creating a note with collaborator and program sources.
     *
     * @param CollaboratorRemovedFromProgram $event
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
                'collaborator_removed_from_program',
                'collaborator',
                $collaboratorId,
                [...$sources, ...$this->member->sourcesForId($event->getActorId())],
                $this->member->detailsForId($event->getActorId())
            );
        } catch (Throwable $e) {
            $this->logger->error($e->getMessage(), ['exception' => $e]);
        }
    }
}
