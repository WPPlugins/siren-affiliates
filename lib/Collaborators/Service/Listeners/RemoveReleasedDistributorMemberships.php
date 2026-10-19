<?php

namespace Siren\Collaborators\Service\Listeners;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Collaborators\Core\Events\CollaboratorDeleting;
use Siren\Collaborators\Core\Interfaces\ReleasedDistributorMemberships;

/**
 * On an edition without distributors, removes a collaborator's rows from the
 * distributor membership table a released Lite build created, just before
 * the collaborator is deleted.
 *
 * A foreign key ties each row to its collaborator, so a store that added
 * collaborators to distributors could not delete them otherwise. Nothing
 * else in that table, or in the distributors table, is touched. A store that
 * never had the table skips this. Where distributors ship, their own
 * listener does this instead, so this is registered only where they don't.
 *
 * @implements CanHandle<CollaboratorDeleting>
 * @see \Siren\Distributions\Core\Listeners\RemoveDeletedCollaboratorFromDistributors
 */
class RemoveReleasedDistributorMemberships implements CanHandle
{
    public function __construct(protected ReleasedDistributorMemberships $memberships)
    {
    }

    /**
     * @param CollaboratorDeleting $event
     * @throws DatastoreErrorException When the rows could not be removed, which stops the delete.
     */
    public function handle(Event $event): void
    {
        $this->memberships->removeFor($event->getCollaboratorId());
    }
}
