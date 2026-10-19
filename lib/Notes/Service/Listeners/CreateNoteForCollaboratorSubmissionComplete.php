<?php

namespace Siren\Notes\Service\Listeners;

use Throwable;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Collaborators\Core\Events\CollaboratorSubmissionComplete;
use Siren\Notes\Core\Services\NoteCreateService;
use Siren\EventForwarding\Core\Services\EventOriginContext;

/**
 * Creates a note when a collaborator completes their submission.
 *
 * Captures the collaborator as the sole note source. The submission source string
 * is available on the event but not stored separately; the blueprint key identifies
 * the note type.
 *
 * A sign-up raised again from a Siren Cloud webhook gets no note here. Cloud
 * keeps its own, and a note on this site would name Cloud's collaborator ID.
 *
 * @see \Siren\Collaborators\Core\Events\CollaboratorSubmissionComplete
 * @see \Siren\Notes\Core\Services\NoteCreateService::createNote()
 */
class CreateNoteForCollaboratorSubmissionComplete implements CanHandle
{
    public function __construct(
        protected NoteCreateService $noteCreateService,
        protected LoggerStrategy $logger,
        protected EventOriginContext $origin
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
        if ($this->origin->isRaisingFromCloud()) {
            return;
        }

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
