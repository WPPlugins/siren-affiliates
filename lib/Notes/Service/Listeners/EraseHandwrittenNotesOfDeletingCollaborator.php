<?php

namespace Siren\Notes\Service\Listeners;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Collaborators\Core\Events\CollaboratorDeleting;
use Siren\Notes\Service\Services\HandwrittenNoteService;

/**
 * Removes the notes members wrote by hand about a collaborator, as the
 * collaborator is permanently deleted or erased, before their row changes.
 *
 * The notes Siren writes hold no personal data, so they stay as history. What
 * a member typed is free text and can name the person, so it goes with them.
 *
 * @implements CanHandle<CollaboratorDeleting>
 */
class EraseHandwrittenNotesOfDeletingCollaborator implements CanHandle
{
    public function __construct(
        protected HandwrittenNoteService $notes,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * @param CollaboratorDeleting $event
     */
    public function handle(Event $event): void
    {
        try {
            $this->notes->eraseForRecord('collaborator', $event->getCollaboratorId());
        } catch (DatastoreErrorException $e) {
            // This runs before the collaborator's row changes, so a failure
            // stops the delete or the erasure with nothing done. The caller
            // can run it again, and it finds the person and these notes again.
            $this->logger->logException($e);

            throw $e;
        }
    }
}
