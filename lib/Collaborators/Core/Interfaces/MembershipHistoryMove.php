<?php

namespace Siren\Collaborators\Core\Interfaces;

use DateTimeInterface;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Collaborators\Core\Models\MembershipCause;

/**
 * Moves one collaborator record's membership history to another, for a
 * merge of two records of one person.
 *
 * A merge moves the merged record's membership rows to the survivor and then
 * deletes the merged record, whose delete takes every hold still naming it.
 * Moving the holds first keeps the history of the memberships the merge
 * carries over.
 *
 * The hold table's handler binds it,
 * {@see \Siren\Collaborators\Database\Service\Datastores\MembershipHold\MembershipHoldDatabaseDatastoreHandler}.
 * Merging records happens only on Siren Cloud, so nothing on a site that
 * reads its records from Cloud resolves it.
 */
interface MembershipHistoryMove
{
    /**
     * Gives every hold of $fromId, open and ended, at every place, to
     * $intoId, in the caller's organization.
     *
     * An open hold of $fromId whose cause the survivor already holds open
     * at the same place would make two open holds of one cause, which the
     * open-hold key refuses. It is ended first, at $at, with $clashCause and
     * finished, and then moved, so the survivor keeps its own open hold of
     * that cause and the history keeps both. Every other hold moves as it
     * is: its cause, start, end and kept row fields stay.
     *
     * Holds of another organization are never read or changed. Nothing is
     * announced: a merge is neither a join nor a leave.
     *
     * At most three statements, whatever the count: one update ending the
     * clashing open holds, and one update giving the holds to the survivor,
     * after one read where the implementation needs it.
     *
     * @return int How many holds moved to the survivor.
     * @throws DatastoreErrorException
     */
    public function moveToCollaborator(int $fromId, int $intoId, MembershipCause $clashCause, DateTimeInterface $at): int;
}
