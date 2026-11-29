<?php

namespace Siren\Collaborators\Core\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Collaborators\Core\Models\MembershipPlace;

/**
 * Deletes membership history along with the record it is about. A permanent
 * delete of a collaborator, or an erasure of the person behind one, and a
 * permanent delete of a program, distributor or collaborator group are not
 * leaves, so nothing is ended or announced. The holds just go.
 *
 * A site that keeps history binds the hold table's handler,
 * {@see \Siren\Collaborators\Database\Service\Datastores\MembershipHold\MembershipHoldDatabaseDatastoreHandler},
 * which sends one DELETE per call through DeleteWhereInStrategy, scoped to
 * the caller's organization, with every value bound as a parameter. A site
 * that reads its records from Siren Cloud keeps no history and binds
 * {@see \Siren\Collaborators\Remote\Service\Services\UnkeptMembershipHistoryDeletion},
 * which deletes nothing.
 */
interface MembershipHistoryDeletion
{
    /**
     * Deletes every hold of a collaborator, open and ended, at every place.
     *
     * @throws DatastoreErrorException
     */
    public function deleteForCollaborator(int $collaboratorId): void;

    /**
     * Deletes every hold at a place, open and ended, whoever holds it.
     *
     * @throws DatastoreErrorException
     */
    public function deleteForPlace(MembershipPlace $place): void;
}
