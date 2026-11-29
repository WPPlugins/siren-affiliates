<?php

namespace Siren\Collaborators\Core\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Collaborators\Core\Exceptions\MembershipWriteInterrupted;
use Siren\Collaborators\Core\Models\MembershipCause;

/**
 * One kind of place a collaborator can be a member of: a program, a
 * distributor or a collaborator group.
 *
 * Each kind lives in its own domain and registers itself in the membership
 * kind registry. The {@see \Siren\Collaborators\Core\Services\MembershipLedger}
 * reaches a kind's rows only through this contract. Programs ship in every
 * edition, distributors from Essentials and collaborator groups from Plus, so
 * a build lists only the kinds it has.
 *
 * A kind reads and writes the rows that make someone a member, the rows every
 * reader of membership reads. It writes no history. A collaborator group
 * raises its own member added and removed events for each row it writes or
 * deletes, as `CollaboratorGroupMemberDatastore::replaceMembers()` does.
 *
 * addMembers answers from its own inserts, and removeMembers from its own
 * read of who was there. Every method that takes a place first checks that
 * the place exists in the caller's organization, and addMembers also checks each collaborator,
 * because the ledger calls kinds with no route middleware in front of it.
 * placeIdsOf checks the collaborator. Every read, and the delete in
 * removeMembers, is scoped to the caller's organization. Old data can hold a
 * row another organization wrote naming this organization's place and
 * collaborator, from before organizations were checked, and no method sees
 * or deletes it.
 *
 * Membership worked out at read time, such as a program reached through a
 * collaborator group, is not a row and is never seen or written here.
 */
interface MembershipKind
{
    /**
     * The kind, as a {@see \Siren\Collaborators\Core\Models\MembershipPlace}
     * names it: "program", "distributor" or "collaborator_group".
     */
    public static function getId(): string;

    /**
     * The row of each of these collaborators that has one at this place, in
     * one read, with the row's own fields, such as a group member's
     * metadata, which a removal keeps on the holds it ends. A kind whose rows carry nothing but
     * the two ids gives an empty array for each member.
     *
     * @param list<int> $collaboratorIds
     * @return array<int, array<string, mixed>> Collaborator id => fields, members only, in the order given.
     * @throws RecordNotFoundException When the place does not exist in the caller's organization.
     * @throws DatastoreErrorException When the read cannot be made. A read that could not reach the rows never answers as if no row were there, because a removal deletes only what this read finds.
     */
    public function rowsOf(int $placeId, array $collaboratorIds): array;

    /**
     * Writes a row for each collaborator, one insert each, as the junction
     * datastores write. A duplicate key, whether the datastore throws
     * DuplicateEntryException or the database refuses the insert with a
     * duplicate entry that {@see \Siren\Core\Support\DuplicateKeyError}
     * recognizes, means the row is there, and the collaborator is left as
     * they are. Any other failure propagates.
     *
     * @param list<int> $collaboratorIds
     * @param array<int, array<string, mixed>> $rows Collaborator id => fields, such as a group route's metadata.
     * @return list<int> The collaborators whose row this call wrote, in the order given.
     * @throws RecordNotFoundException When the place or a collaborator does not exist in the caller's organization. Nothing is written.
     * @throws \InvalidArgumentException When the fields given for a collaborator cannot be stored, such as group metadata that cannot be encoded as JSON. The whole list is refused before the first insert, so nothing is written.
     * @throws MembershipWriteInterrupted When an insert fails after this call wrote some rows. It names those collaborators.
     * @throws DatastoreErrorException When the first insert fails, before any row is written.
     */
    public function addMembers(int $placeId, array $collaboratorIds, MembershipCause $cause, array $rows = []): array;

    /**
     * Deletes these collaborators' rows: one read of which rows are there,
     * then one DELETE of those per 500 through DeleteWhereInStrategy. It
     * answers the collaborators the read found, all of whose rows are gone
     * after the call.
     *
     * Another write that deletes one of those rows between the read and the
     * delete, in the same instant, is the race main's count-then-delete
     * accepts too: both answer the row as theirs.
     *
     * @param list<int> $collaboratorIds
     * @return list<int> The collaborators the read found and the delete removed, in the order given.
     * @throws RecordNotFoundException When the place does not exist in the caller's organization.
     * @throws DatastoreErrorException When the read or the delete cannot be made. The read never answers as if no row were there when it could not reach the rows, so a removal never answers "not there" for a member it could not see.
     */
    public function removeMembers(int $placeId, array $collaboratorIds, MembershipCause $cause): array;

    /**
     * Deletes these collaborators' rows at a place that no longer exists,
     * such as a row older data left behind, without reading the place. It
     * raises no member event, since there is no place to have left, and
     * answers how many rows it deleted. The ledger is not involved: no hold
     * is opened or ended.
     *
     * @param list<int> $collaboratorIds
     * @return int The rows deleted.
     * @throws DatastoreErrorException When the read or the delete cannot be made.
     */
    public function deleteRowsAtMissingPlace(int $placeId, array $collaboratorIds): int;

    /**
     * The places of this kind where the collaborator has a row, in one read.
     *
     * @return list<int>
     * @throws RecordNotFoundException When the collaborator does not exist in the caller's organization.
     * @throws DatastoreErrorException
     */
    public function placeIdsOf(int $collaboratorId): array;
}
