<?php

namespace Siren\Collaborators\Core\Services;

use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Collaborators\Core\Events\CollaboratorDeletionRequested;
use Siren\Collaborators\Core\Exceptions\CollaboratorDeletionRefusedException;

/**
 * Asks the other domains whether a collaborator may be permanently deleted or
 * erased, before anything is removed.
 *
 * Every path that removes a collaborator asks here: the datastore's delete,
 * which the delete route, the bulk permanent delete and the merge all end in,
 * and the erasure a person's privacy request runs. The bulk action asks for
 * the whole list first, so a refusal then leaves every collaborator in it as
 * they were. It asks again for each one as it deletes, and a refusal then
 * stops the run and names who was already deleted.
 */
class CollaboratorDeletionGuard
{
    public function __construct(protected EventStrategy $events)
    {
    }

    /**
     * @throws CollaboratorDeletionRefusedException When a domain refuses, with what to do first.
     */
    public function assertCanDelete(int $collaboratorId): void
    {
        $this->events->broadcast(new CollaboratorDeletionRequested($collaboratorId));
    }
}
