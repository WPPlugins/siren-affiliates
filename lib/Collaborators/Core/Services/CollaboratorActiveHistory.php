<?php

namespace Siren\Collaborators\Core\Services;

use Siren\Vendor\PHPNomad\Datastore\Events\RecordCreated;
use Siren\Vendor\PHPNomad\Datastore\Events\RecordUpdated;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Collaborators\Core\Events\CollaboratorStatusWritten;
use Siren\Collaborators\Core\Interfaces\ApprovedAtDates;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Utilities\Core\Interfaces\MomentLedger;

/**
 * Remembers whether a collaborator has been active, on every edition and on
 * Siren Cloud.
 *
 * Every way a person becomes active writes the collaborators datastore (an
 * approval, a manager's edit or a create through the API, a bulk action, a
 * recipe, a move and an invitation's acceptance), so
 * {@see \Siren\Collaborators\Service\Listeners\RememberCollaboratorWasActive}
 * listens to the datastore's own record events and records the fact here.
 * It is kept once, in the moment ledger, under `collaborator-was-active:{id}`,
 * and never removed, so a person made active once and set back to pending
 * has still been active.
 *
 * A person who joins on their way in (their email isn't confirmed, they wait
 * for review, or they were invited) is remembered too, under
 * `collaborator-joined-on-the-way-in:{id}`, as the record is made, and so is
 * a person on their way in with no sign of having been active when the
 * one-time step runs ({@see \Siren\Obligations\Core\Services\EarlierActiveCollaborators}).
 *
 * A person has never been active ({@see neverActive()}) only when both facts
 * say so: they joined on their way in, and they were never recorded as
 * active. A date of first becoming active ({@see ApprovedAtDates}, kept on
 * Plus and up and on Siren Cloud) counts as having been active too, so one
 * lost write of the was-active fact cancels nothing of an active person's. With neither fact, the person was there before Siren kept them,
 * or arrived by a move, and they count as having been active. Being wrong
 * that way pays someone. Being wrong the other way would cancel what a
 * person earned, so the rule is strict.
 *
 * A third fact, under `collaborator-turned-away-before-active:{id}`, records
 * a decision to turn a person away: a write that moved a never active person
 * from a status on their way in to `inactive` or `rejected`, or from
 * `inactive` to `rejected` ({@see turnedAway()}). Only that decision cancels
 * what they earned. A person restored from the trash comes back `inactive`
 * without it, since Siren keeps no status from before the trash, and what
 * they earned waits until they are active or rejected.
 *
 * The condition sets module keeps its own first-active date
 * (`StampCollaboratorApprovedAt`) for the `joined_days` condition, but only
 * on Plus and up and on Siren Cloud. These facts are the ones every edition
 * keeps, and that date is read beside them where it exists.
 */
class CollaboratorActiveHistory
{
    public function __construct(protected MomentLedger $moments, protected ?ApprovedAtDates $approvals = null)
    {
    }

    /**
     * Records that the collaborator is active now. Recording it again
     * changes nothing.
     */
    public function remember(int $collaboratorId): void
    {
        $this->moments->first(self::key($collaboratorId));
    }

    /**
     * Whether the collaborator was recorded as active at some time.
     *
     * @throws DatastoreErrorException When the ledger cannot be read.
     */
    public function wasActive(int $collaboratorId): bool
    {
        return $this->moments->recordedOf([self::key($collaboratorId)]) !== [];
    }

    /**
     * Records that the collaborator joined on their way in. Recording it
     * again changes nothing.
     */
    public function rememberJoinedOnTheWayIn(int $collaboratorId): void
    {
        $this->moments->first(self::joinedOnTheWayInKey($collaboratorId));
    }

    /**
     * Whether the collaborator joined on their way in and was never recorded
     * as active.
     *
     * @throws DatastoreErrorException When the ledger cannot be read.
     */
    public function neverActive(int $collaboratorId): bool
    {
        return isset($this->neverActiveOf([$collaboratorId])[$collaboratorId]);
    }

    /**
     * The collaborators from the list who joined on their way in and were
     * never recorded as active, with one read of the ledger.
     *
     * @param int[] $collaboratorIds
     * @return array<int, true>
     * @throws DatastoreErrorException When the ledger cannot be read.
     */
    public function neverActiveOf(array $collaboratorIds): array
    {
        $keys = [];
        foreach (array_unique(array_map('intval', $collaboratorIds)) as $collaboratorId) {
            $keys[] = self::key($collaboratorId);
            $keys[] = self::joinedOnTheWayInKey($collaboratorId);
        }

        if ($keys === []) {
            return [];
        }

        $recorded = array_flip($this->moments->recordedOf($keys));
        $never = [];
        foreach (array_unique(array_map('intval', $collaboratorIds)) as $collaboratorId) {
            if (isset($recorded[self::joinedOnTheWayInKey($collaboratorId)]) && !isset($recorded[self::key($collaboratorId)])) {
                $never[$collaboratorId] = true;
            }
        }

        return array_diff_key($never, $this->approvedOf(array_keys($never)));
    }

    /** The most collaborators one read of the ledger covers. */
    public const PAGE = 200;

    /**
     * The collaborators from the list who joined on their way in and were
     * never active ({@see neverActiveOf()}), each with whether they were
     * turned away ({@see turnedAwayBeforeActive()}). One read of the ledger
     * and one of the dates of first becoming active for each 200 people, so
     * a payout run that meets thousands of switched off people reads their
     * facts a page at a time.
     *
     * @param int[] $collaboratorIds
     * @return array<int, bool> Whether each never active person was turned away.
     * @throws DatastoreErrorException When the ledger cannot be read.
     */
    public function neverActiveStatesOf(array $collaboratorIds): array
    {
        $states = [];

        foreach (array_chunk(array_values(array_unique(array_map('intval', $collaboratorIds))), self::PAGE) as $page) {
            $keys = [];
            foreach ($page as $collaboratorId) {
                $keys[] = self::key($collaboratorId);
                $keys[] = self::joinedOnTheWayInKey($collaboratorId);
                $keys[] = self::turnedAwayKey($collaboratorId);
            }

            $recorded = array_flip($this->moments->recordedOf($keys));
            $never = [];
            foreach ($page as $collaboratorId) {
                if (isset($recorded[self::joinedOnTheWayInKey($collaboratorId)]) && !isset($recorded[self::key($collaboratorId)])) {
                    $never[$collaboratorId] = isset($recorded[self::turnedAwayKey($collaboratorId)]);
                }
            }

            $states += array_diff_key($never, $this->approvedOf(array_keys($never)));
        }

        return $states;
    }

    /**
     * Records that the collaborator was turned away while they were on their
     * way in. Recording it again changes nothing.
     */
    public function rememberTurnedAway(int $collaboratorId): void
    {
        $this->moments->first(self::turnedAwayKey($collaboratorId));
    }

    /**
     * Whether the collaborator was turned away before they were ever active:
     * they joined on their way in, were never recorded as active, and a
     * write moved them from a status on their way in to one that turns them
     * away. One read of the ledger.
     *
     * @throws DatastoreErrorException When the ledger cannot be read.
     */
    public function turnedAwayBeforeActive(int $collaboratorId): bool
    {
        $recorded = array_flip($this->moments->recordedOf([
            self::key($collaboratorId),
            self::joinedOnTheWayInKey($collaboratorId),
            self::turnedAwayKey($collaboratorId),
        ]));

        return isset($recorded[self::joinedOnTheWayInKey($collaboratorId)], $recorded[self::turnedAwayKey($collaboratorId)])
            && !isset($recorded[self::key($collaboratorId)])
            && $this->approvedOf([$collaboratorId]) === [];
    }

    /**
     * The collaborators from the list who carry a date of first becoming
     * active ({@see ApprovedAtDates}), a second sign that they have been
     * active if the was-active write was lost.
     *
     * @param int[] $collaboratorIds
     * @return array<int, true>
     * @throws DatastoreErrorException
     */
    protected function approvedOf(array $collaboratorIds): array
    {
        return $collaboratorIds === [] || $this->approvals === null ? [] : $this->approvals->approvedOf($collaboratorIds);
    }

    /**
     * The collaborator a status write may have turned away, or null: one
     * moved from a status on their way in to `inactive` or `rejected`, or
     * from `inactive` to `rejected`. The second is how a manager turns away
     * a never active person restored from the trash, who comes back
     * `inactive`. For a person who has been active, or who was there before
     * Siren kept these facts, it changes nothing
     * ({@see turnedAwayBeforeActive()}). A restore from the trash, or any
     * other write, turns no one away.
     */
    public static function turnedAway(Event $event): ?int
    {
        if (!$event instanceof CollaboratorStatusWritten) {
            return null;
        }

        $fromWayIn = CollaboratorAvailabilityService::isOnTheirWayIn($event->getFrom())
            && in_array($event->getTo(), CollaboratorAvailabilityService::TURNED_AWAY, true);
        $rejectedWhileInactive = $event->getFrom() === 'inactive' && $event->getTo() === 'rejected';

        return $fromWayIn || $rejectedWhileInactive ? $event->getCollaboratorId() : null;
    }

    /**
     * The collaborator a datastore record event made on their way in, or
     * null: `RecordCreated` for a collaborator whose status is one of a
     * person on their way in.
     */
    public static function joinedOnTheWayIn(Event $event): ?int
    {
        if (!$event instanceof RecordCreated) {
            return null;
        }

        $record = $event->getRecord();

        return $record instanceof Collaborator && CollaboratorAvailabilityService::isOnTheirWayIn($record->getStatus()) ? $record->getId() : null;
    }

    /**
     * The collaborator a datastore record event made active, or null when it
     * made no one active: `RecordCreated` for a collaborator made active, or
     * `RecordUpdated` whose data sets status `active`.
     */
    public static function madeActive(Event $event): ?int
    {
        if ($event instanceof RecordCreated) {
            $record = $event->getRecord();

            return $record instanceof Collaborator && $record->getStatus() === 'active' ? $record->getId() : null;
        }

        if ($event instanceof RecordUpdated && $event->getType() === Collaborator::class && ($event->getData()['status'] ?? null) === 'active') {
            $id = $event->getIdentity()['id'] ?? null;

            return is_numeric($id) ? (int) $id : null;
        }

        return null;
    }

    public static function key(int $collaboratorId): string
    {
        return 'collaborator-was-active:' . $collaboratorId;
    }

    public static function joinedOnTheWayInKey(int $collaboratorId): string
    {
        return 'collaborator-joined-on-the-way-in:' . $collaboratorId;
    }

    public static function turnedAwayKey(int $collaboratorId): string
    {
        return 'collaborator-turned-away-before-active:' . $collaboratorId;
    }
}
