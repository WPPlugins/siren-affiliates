<?php

namespace Siren\Notes\Service\Listeners;

use Throwable;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Collaborators\Core\Events\CollaboratorAccountReady;
use Siren\Notes\Core\Services\NoteCreateService;

/**
 * Creates a note when a collaborator's account becomes ready.
 *
 * Captures the collaborator as the sole note source.
 *
 * @see \Siren\Collaborators\Core\Events\CollaboratorAccountReady
 * @see \Siren\Notes\Core\Services\NoteCreateService::createNote()
 */
class CreateNoteForCollaboratorAccountReady implements CanHandle
{
    public function __construct(
        protected NoteCreateService $noteCreateService,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * Handles the CollaboratorAccountReady event by creating a note with the collaborator as source.
     *
     * @param CollaboratorAccountReady $event
     * @return void
     */
    public function handle(Event $event): void
    {
        $collaborator = $event->getCollaborator();

        $sources = [
            ['sourceId' => $collaborator->getId(), 'sourceType' => 'collaborator'],
        ];

        try {
            $this->noteCreateService->createNote(
                'collaborator_account_ready',
                'collaborator',
                $collaborator->getId(),
                $sources
            );
        } catch (Throwable $e) {
            $this->logger->error($e->getMessage(), ['exception' => $e]);
        }
    }
}
