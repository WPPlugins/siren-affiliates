<?php

namespace Siren\Collaborators\Core\Datastores\MembershipHold\Interfaces;

use DateTimeInterface;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasCounts;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasPrimaryKey;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasWhere;
use Siren\Collaborators\Core\Models\MembershipCause;
use Siren\Collaborators\Core\Models\MembershipHold;
use Siren\Collaborators\Core\Models\MembershipPlace;

/**
 * Storage for membership holds. Every read and write stays inside the
 * caller's organization.
 *
 * open is one insert per 500 holds through InsertIgnoringDuplicatesStrategy,
 * and endOpen one update per 500 collaborators through
 * SetWhereNullInStrategy, guarded by endedAt IS NULL. Each answers how many
 * holds it changed.
 *
 * Every statement binds its values, such as a place type, an id or a cause,
 * as parameters, as the strategies do. Only identifiers, which are code
 * constants, go into the SQL text.
 *
 * openHolds, forCollaborator, openForCollaborator and due read the table
 * itself on every call, never the framework's model cache, so a read after
 * another request's write sees that write.
 *
 * The time limit (docs/architecture/enrollers-time-limit.md) adds the end a
 * hold opens with, the read of the holds whose time is up, and the single
 * hold writes the sweep sends: endOne, finish, retryLater and giveUp. Each of
 * those is one guarded UPDATE of one row by id in the caller's organization,
 * through SetWhereNullInStrategy, and answers 1 when it changed the row and
 * 0 when its guard or the organization left the row alone.
 */
interface MembershipHoldDatastoreHandler extends Datastore, DatastoreHasWhere, DatastoreHasCounts, DatastoreHasPrimaryKey
{
    /**
     * Opens one hold per collaborator for the cause, in one insert per 500
     * collaborators. A collaborator who already has an open hold of this
     * cause at this place keeps it, and no second one is written. The hold
     * stores the cause's depth and its open key, the cause's key().
     *
     * @param list<int> $collaboratorIds
     * @param DateTimeInterface|null $startedAt Null only for a membership from before history.
     * @param DateTimeInterface|null $endsAt When the hold's time runs out, stored as endsAt on every hold this call writes. Null, the default, for a hold with no end.
     * @return int How many holds this call wrote.
     * @throws DatastoreErrorException
     */
    public function open(MembershipPlace $place, array $collaboratorIds, MembershipCause $cause, ?DateTimeInterface $startedAt, ?DateTimeInterface $endsAt = null): int;

    /**
     * The open holds of these collaborators at this place, by id, in one
     * read.
     *
     * With $withEndingsInFlight (packet S6-P1,
     * docs/architecture/enrollers-time-limit.md), the same read also
     * answers holds ended and not finished: the condition is `finishedAt
     * IS NULL` in place of `endedAt IS NULL`. Every ending but the time
     * limit run's is finished in the statement that writes it, so these are
     * the run's endings in flight. A caller tells them apart by
     * getEndedAt(). The default answers open holds only, as before.
     *
     * @param list<int> $collaboratorIds
     * @return list<MembershipHold>
     * @throws DatastoreErrorException
     */
    public function openHolds(MembershipPlace $place, array $collaboratorIds, bool $withEndingsInFlight = false): array;

    /**
     * Ends the open holds of these collaborators at this place, one update
     * per 500 collaborators. It sets endedAt and finishedAt to $at, the end
     * cause's source, record and depth, and $rowData as JSON when given, and
     * clears the open key. With $ofCause it ends only the holds whose open
     * key is that cause's key().
     *
     * @param list<int> $collaboratorIds
     * @param array<string, mixed>|null $rowData The deleted row's own fields. The enroller slice decides how a put-back uses them.
     * @return int How many holds this call ended.
     * @throws DatastoreErrorException
     */
    public function endOpen(
        MembershipPlace $place,
        array $collaboratorIds,
        MembershipCause $endCause,
        DateTimeInterface $at,
        ?MembershipCause $ofCause = null,
        ?array $rowData = null
    ): int;

    /**
     * Every hold of a collaborator, open and ended, at every place, by id,
     * in one read.
     *
     * @return list<MembershipHold>
     * @throws DatastoreErrorException
     */
    public function forCollaborator(int $collaboratorId): array;

    /**
     * Every hold of these collaborators, open and ended, at every place, by
     * id, in one read, as {@see forCollaborator()} reads one person's. An
     * empty list reads nothing. The caller keeps the list short: the set
     * change count of the enrollers asks for at most 500.
     *
     * @param list<int> $collaboratorIds
     * @return list<MembershipHold>
     * @throws DatastoreErrorException
     */
    public function forCollaborators(array $collaboratorIds): array;

    /**
     * Every open hold of a collaborator, at every place, by id, in one read.
     * No ended hold is read, however many the collaborator has, so the cost
     * follows what they hold now and not their history.
     *
     * @return list<MembershipHold>
     * @throws DatastoreErrorException
     */
    public function openForCollaborator(int $collaboratorId): array;

    /**
     * The holds whose time is up, for the time limit sweep, in the caller's
     * organization, by id, at most $limit of them. One read: a single
     * statement, `(SELECT ...) UNION ALL (SELECT ...) ORDER BY id LIMIT
     * $limit`, whose two parts each read one index:
     *
     * 1. Open holds with endsAt at or before $now, through the
     *    (orgId, endedAt, endsAt) index, so `endedAt IS NULL AND endsAt <=
     *    $now`. A hold with no end has endsAt null and is never in range.
     * 2. Ended holds that are not finished, through the
     *    (orgId, finishedAt, endedAt) index, so `finishedAt IS NULL AND
     *    endedAt IS NOT NULL`. Only the run leaves an ending unfinished, so
     *    these are its own endings still in flight.
     *
     * Both parts leave out a hold given up on (deadAt set) and a hold whose
     * nextAttemptAt is after $now. On Siren Cloud both parts also leave out
     * a hold a store's move copied while that store has not cut over, one
     * primary key probe of the mappings for each hold in range, so the cap
     * counts only holds the run may act on (S16-F8). With no hold due it reads no row besides
     * the index lookups, so an org with no holds that have an end costs one
     * indexed read a run, however many holds it has. Neither part may scan
     * the table: the storage test seeds 300 holds that are not due and
     * pins the rows the read touches.
     *
     * @param int $limit At least 1.
     * @return list<MembershipHold>
     * @throws DatastoreErrorException
     */
    public function due(DateTimeInterface $now, int $limit): array;

    /**
     * Ends one open hold: endedAt $at, the end cause's source, record and
     * depth, the open key cleared, and $rowData as JSON when given. With
     * $finished it sets finishedAt to $at in the same statement, and
     * without it leaves finishedAt null, an ending still in flight, and
     * sets nextAttemptAt to $at plus one hour in the same statement. That
     * leases the ending to its caller: due() leaves it out until a caller
     * that died would be retried anyway, so a second run never reads an
     * ending another run has in hand. Guarded by endedAt IS NULL, so a hold
     * another call ended stays as that call left it.
     *
     * @param array<string, mixed>|null $rowData The membership row's own fields, as endOpen keeps them.
     * @return int 1 when it ended the hold, 0 otherwise.
     * @throws DatastoreErrorException
     */
    public function endOne(int $holdId, MembershipCause $endCause, DateTimeInterface $at, bool $finished, ?array $rowData = null): int;

    /**
     * Leases an ending in flight to its caller for an hour: nextAttemptAt
     * $at plus one hour, in one statement guarded by endedAt IS NOT NULL,
     * finishedAt IS NULL, deadAt IS NULL, and nextAttemptAt IS NULL or not
     * after $at. Two callers that read the same due hold cannot both get
     * it: the first moves nextAttemptAt past $at, so the second's guard
     * fails. An open hold is leased by its claim, holds.endOne not
     * finished, so this takes only one already ended. Packet S6-F6.
     *
     * @return int 1 when this call took the lease, 0 otherwise.
     * @throws DatastoreErrorException
     */
    public function lease(int $holdId, DateTimeInterface $at): int;

    /**
     * Sets finishedAt to $at, guarded by finishedAt IS NULL.
     *
     * @return int 1 when it finished the hold, 0 otherwise.
     * @throws DatastoreErrorException
     */
    public function finish(int $holdId, DateTimeInterface $at): int;

    /**
     * Records a failed attempt at the hold's ending: attempts, lastError and
     * nextAttemptAt as given. Guarded by finishedAt IS NULL.
     *
     * @param string $error What went wrong, at most 255 characters, never a person's details.
     * @return int 1 when it changed the hold, 0 otherwise.
     * @throws DatastoreErrorException
     */
    public function retryLater(int $holdId, int $attempts, string $error, DateTimeInterface $nextAttemptAt): int;

    /**
     * Gives up on the hold's ending: deadAt $at, attempts and lastError as
     * given, nextAttemptAt cleared. Guarded by
     * finishedAt IS NULL. A hold given up on is never due again.
     *
     * @param string $error What went wrong, at most 255 characters, never a person's details.
     * @return int 1 when it changed the hold, 0 otherwise.
     * @throws DatastoreErrorException
     */
    public function giveUp(int $holdId, int $attempts, string $error, DateTimeInterface $at): int;

    /**
     * Opens a hold that puts back a membership an ended hold records (slice
     * 14, packet S14-P3): the ended hold's collaborator and place, the
     * cause given with its depth and open key, started at $startedAt, the
     * ended hold's `endsAt` (so a put-back trial still ends when it would
     * have, fix S14-M3), and `restoredFromId` the ended hold's id. The retry
     * columns take their defaults: no attempts, no next attempt, no error,
     * not given up on, not finished. One insert, through
     * InsertIgnoringDuplicatesStrategy as open() writes, so a collaborator
     * who already holds an open hold of this cause at the place keeps it and
     * nothing is written. Scoped to the org as open() is. It writes no
     * membership row.
     *
     * @return int 1 when it wrote the hold, 0 when the cause already held one open there.
     * @throws \InvalidArgumentException When $ended is still open, so only an ended hold is ever put back.
     * @throws DatastoreErrorException
     */
    public function reopen(MembershipHold $ended, MembershipCause $cause, DateTimeInterface $startedAt): int;

    /**
     * Whether any collaborator has an open hold of this source and record
     * in the org that is not a put-back, whatever its depth and place
     * (slice 14, packet S14-P3, round 3, ruling 5): `endedAt` null and
     * `restoredFromId` null. A put-back is left out because undo never ends
     * one. One indexed read of one row. An enroller's delete asks it before
     * it deletes an enroller that would still undo, so it counts exactly
     * the holds an undo would end.
     *
     * @throws DatastoreErrorException
     */
    public function anyOpenAddedBy(string $source, int $sourceId): bool;

    /**
     * How many collaborators hold an open hold of this source and record in
     * the org that is not a put-back, the holds {@see anyOpenAddedBy()}
     * asks about, each person once (slice 32, "Deleting an enroller that
     * still holds people"). One read.
     *
     * @throws DatastoreErrorException
     */
    public function countOpenAddedBy(string $source, int $sourceId): int;

    /**
     * The ids of the collaborators {@see countOpenAddedBy()} counts, by id,
     * each once: at most `$limit` of them, skipping `$offset`, and only
     * those above `$afterId`. One read.
     *
     * @return list<int>
     * @throws DatastoreErrorException
     */
    public function openAddedByCollaborators(string $source, int $sourceId, int $limit, int $offset = 0, int $afterId = 0): array;

    /**
     * Every hold at the place for these collaborators, open or ended, as
     * spans (slice 14, packet S14-P3): its start, its end, when its row
     * was written (the `dateCreated` column) and its end source (round 3). One read for any number of
     * collaborators, scoped to the org, ordered by collaborator and id. A
     * collaborator with no hold there is absent.
     *
     * @param list<int> $collaboratorIds
     * @return array<int, list<\Siren\Collaborators\Core\Models\MembershipHoldSpan>> Collaborator id => spans.
     * @throws DatastoreErrorException
     */
    public function spansAt(MembershipPlace $place, array $collaboratorIds): array;
}
