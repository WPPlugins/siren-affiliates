<?php

namespace Siren\Notes\Service\Listeners;

use Throwable;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Collaborators\Service\Rest\Events\CollaboratorActionEvent;
use Siren\Notes\Core\Services\NoteCreateService;

/**
 * Creates a note when a collaborator's status is changed via a REST action.
 *
 * Listens to the CollaboratorActionEvent (fired by the interceptor chain after
 * bulk or single-item collaborator REST actions), extracts the action and IDs
 * from the request, and creates a note for each affected collaborator.
 *
 * @see \Siren\Collaborators\Service\Rest\Events\CollaboratorActionEvent
 * @see \Siren\Notes\Core\Services\NoteCreateService::createNote()
 */
class CreateNoteForCollaboratorStatusChanged implements CanHandle
{
    /**
     * Collaborator actions that represent a status change worth noting.
     */
    private const STATUS_ACTIONS = [
        'activate' => 'active',
        'reject' => 'rejected',
        'deactivate' => 'inactive',
        'restore' => 'inactive',
        'delete' => 'deleted',
    ];

    public function __construct(
        protected NoteCreateService $noteCreateService,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * Handles the CollaboratorActionEvent by creating notes for status-change actions.
     *
     * @param CollaboratorActionEvent $event
     * @return void
     */
    public function handle(Event $event): void
    {
        if (!$event instanceof CollaboratorActionEvent) {
            return;
        }

        $request = $event->getRequest();
        $action = $request->getParam('action');

        if (!isset(self::STATUS_ACTIONS[$action])) {
            return;
        }

        $ids = $request->getParam('ids');

        if (!is_array($ids)) {
            return;
        }

        foreach ($ids as $id) {
            $this->createNoteForCollaborator((int) $id);
        }
    }

    /**
     * Creates a note for a single collaborator status change.
     *
     * @param int $collaboratorId The collaborator that changed status.
     * @return void
     */
    protected function createNoteForCollaborator(int $collaboratorId): void
    {
        $sources = [
            ['sourceId' => $collaboratorId, 'sourceType' => 'collaborator'],
        ];

        try {
            $this->noteCreateService->createNote(
                'collaborator_status_changed',
                'collaborator',
                $collaboratorId,
                $sources
            );
        } catch (Throwable $e) {
            $this->logger->error($e->getMessage(), ['exception' => $e]);
        }
    }
}
