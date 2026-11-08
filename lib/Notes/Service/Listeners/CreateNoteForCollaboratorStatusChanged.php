<?php

namespace Siren\Notes\Service\Listeners;

use Throwable;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Collaborators\Core\Events\CollaboratorStatusChanged;
use Siren\Notes\Core\Services\NoteCreateService;
use Siren\Notes\Core\Support\StatusChange;
use Siren\Notes\Service\Support\ActingMember;

/**
 * Creates a note for each collaborator whose status a bulk action changed.
 *
 * Listens to {@see CollaboratorStatusChanged}, which the bulk action raises
 * once for each collaborator whose status it wrote, with the status the
 * collaborator held before and the member who asked. A collaborator the
 * action skipped, such as someone only invited, or one that already held the
 * status, gets no note. The note keeps the status before and after, and
 * names the member who made the change.
 *
 * @see \Siren\Collaborators\Core\Events\CollaboratorStatusChanged
 * @see \Siren\Notes\Core\Services\NoteCreateService::createNote()
 */
class CreateNoteForCollaboratorStatusChanged implements CanHandle
{
    public function __construct(
        protected NoteCreateService $noteCreateService,
        protected ActingMember $member,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * @param Event $event
     * @return void
     */
    public function handle(Event $event): void
    {
        if (!$event instanceof CollaboratorStatusChanged) {
            return;
        }

        $change = new StatusChange($event->getNewStatus(), $event->getPreviousStatus());

        // Someone who already held the status has nothing to note.
        if (!$change->isChange()) {
            return;
        }

        $collaboratorId = $event->getCollaboratorId();

        try {
            $this->noteCreateService->createNote(
                'collaborator_status_changed',
                'collaborator',
                $collaboratorId,
                [
                    ['sourceId' => $collaboratorId, 'sourceType' => 'collaborator'],
                    ...$this->member->sourcesForId($event->getActorId()),
                ],
                $change->details() + $this->member->detailsForId($event->getActorId())
            );
        } catch (Throwable $e) {
            $this->logger->error($e->getMessage(), ['exception' => $e]);
        }
    }
}
