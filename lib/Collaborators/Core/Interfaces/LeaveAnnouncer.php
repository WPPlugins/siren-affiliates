<?php

namespace Siren\Collaborators\Core\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Collaborators\Core\Events\CollaboratorLeft;
use Siren\Collaborators\Core\Models\MembershipCause;
use Siren\Collaborators\Core\Models\MembershipChange;

/**
 * Announces the removals a path made through the
 * {@see \Siren\Collaborators\Core\Services\MembershipLedger}, in the same
 * request, once the path hands it the changes it got back.
 *
 * A site that keeps its own records binds
 * {@see \Siren\Collaborators\Core\Services\CollaboratorLeaves}, which raises
 * the per-place removal events and the leave. A site that reads its records
 * from Siren Cloud binds
 * {@see \Siren\Collaborators\Remote\Service\Services\CloudAnnouncedLeaves},
 * which raises the per-place removal events only, because Siren Cloud runs
 * the same removal on its own route and announces the leave there.
 *
 * Both take collaborators in the order a change first reports each one
 * removed, and raise all of one collaborator's events before the next
 * collaborator's. The order of the per-place removal events among one
 * collaborator's places is free.
 */
interface LeaveAnnouncer
{
    /**
     * @param list<MembershipChange> $changes
     * @return list<CollaboratorLeft> The leaves raised, in the order a change first reports each collaborator removed, reading the changes in the order given.
     * @throws DatastoreErrorException When a read the announcer needs fails. The removal events raised before it stand.
     */
    public function announceChanges(array $changes, MembershipCause $cause): array;
}
