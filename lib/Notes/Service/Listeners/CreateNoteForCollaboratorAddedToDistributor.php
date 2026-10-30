<?php

namespace Siren\Notes\Service\Listeners;

use Throwable;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Collaborators\Core\Events\CollaboratorAddedToDistributor;
use Siren\Notes\Core\Services\NoteCreateService;

/**
 * Creates a note when a collaborator is added to a distributor.
 *
 * Captures both the collaborator and the distributor as note sources so the
 * note appears in each one's activity.
 *
 * @see \Siren\Collaborators\Core\Events\CollaboratorAddedToDistributor
 * @see \Siren\Notes\Core\Services\NoteCreateService::createNote()
 *
 * @implements CanHandle<CollaboratorAddedToDistributor>
 */
class CreateNoteForCollaboratorAddedToDistributor implements CanHandle
{
    public function __construct(
        protected NoteCreateService $noteCreateService,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * Handles the CollaboratorAddedToDistributor event by creating a note with collaborator and distributor sources.
     *
     * @param CollaboratorAddedToDistributor $event
     * @return void
     */
    public function handle(Event $event): void
    {
        $collaboratorId = $event->collaboratorId;
        $distributorId = $event->distributorId;

        $sources = [
            ['sourceId' => $collaboratorId, 'sourceType' => 'collaborator'],
            ['sourceId' => $distributorId, 'sourceType' => 'distributor'],
        ];

        try {
            $this->noteCreateService->createNote(
                'collaborator_added_to_distributor',
                'collaborator',
                $collaboratorId,
                $sources
            );
        } catch (Throwable $e) {
            $this->logger->error($e->getMessage(), ['exception' => $e]);
        }
    }
}
