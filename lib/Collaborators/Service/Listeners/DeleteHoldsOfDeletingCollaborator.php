<?php

namespace Siren\Collaborators\Service\Listeners;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Enums\LoggerLevel;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Collaborators\Core\Interfaces\MembershipHistoryDeletion;
use Siren\Collaborators\Core\Events\CollaboratorDeleting;

/**
 * Deletes every hold of a collaborator, open and ended, at every place,
 * through `MembershipHistoryDeletion::deleteForCollaborator()`, as the
 * collaborator is permanently deleted or erased, before their row changes. A
 * group membership's hold keeps the row's free-form metadata, which main
 * deletes with the row, so the holds go with the person too. Deleting a
 * collaborator is not a leave, so it ends no hold and announces nothing.
 *
 * A failed delete is passed to logException at LoggerLevel::Error with the
 * context key collaboratorId and rethrown. This runs before the
 * collaborator's row changes, so the delete or the erasure stops with that
 * row as it was, and a retry finds the person and their holds again, as
 * `EraseHandwrittenNotesOfDeletingCollaborator` does. Main's
 * `CollaboratorDatastore::delete()` deletes the collaborator's program rows
 * before it raises `CollaboratorDeleting`, so after a failed delete those
 * rows are gone while their holds stay. Those holds name memberships that no
 * longer exist and change nothing, and the retry deletes them. On a site that reads
 * its records from Siren Cloud the hold store keeps nothing, so this deletes
 * nothing.
 *
 * @implements CanHandle<CollaboratorDeleting>
 */
class DeleteHoldsOfDeletingCollaborator implements CanHandle
{
    public function __construct(
        protected MembershipHistoryDeletion $holds,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * @param CollaboratorDeleting $event
     * @throws DatastoreErrorException
     */
    public function handle(Event $event): void
    {
        $collaboratorId = $event->getCollaboratorId();

        try {
            $this->holds->deleteForCollaborator($collaboratorId);
        } catch (DatastoreErrorException $e) {
            // The collaborator's row has not changed yet, so stopping here
            // leaves the person to be found again by a retry, holds and all.
            $this->logger->logException(
                $e,
                'The membership history of a collaborator being deleted could not be deleted, so the delete stops.',
                ['collaboratorId' => $collaboratorId],
                LoggerLevel::Error
            );

            throw $e;
        }
    }
}
