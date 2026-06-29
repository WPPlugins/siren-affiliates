<?php

namespace Siren\Notes\Service\Listeners;

use Throwable;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Collaborators\Core\Events\CollaboratorSubmissionComplete;
use Siren\Notes\Core\Services\NoteCreateService;

/**
 * Creates a note when a collaborator completes their submission.
 *
 * Captures the collaborator as the sole note source. The submission source string
 * is available on the event but not stored separately; the blueprint key identifies
 * the note type.
 *
 * @see \Siren\Collaborators\Core\Events\CollaboratorSubmissionComplete
 * @see \Siren\Notes\Core\Services\NoteCreateService::createNote()
 */
class CreateNoteForCollaboratorSubmissionComplete implements CanHandle
{
    public function __construct(
        protected NoteCreateService $noteCreateService,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * Handles the CollaboratorSubmissionComplete event by creating a note with the collaborator as source.
     *
     * @param CollaboratorSubmissionComplete $event
     * @return void
     */
    public function handle(Event $event): void
    {
        $collaborator = $event->collaborator;

        $sources = [
            ['sourceId' => $collaborator->getId(), 'sourceType' => 'collaborator'],
        ];

        try {
            $this->noteCreateService->createNote(
                'collaborator_submission_complete',
                'collaborator',
                $collaborator->getId(),
                $sources
            );
        } catch (Throwable $e) {
            $this->logger->error($e->getMessage(), ['exception' => $e]);
        }
    }
}
