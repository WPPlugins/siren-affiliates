<?php

namespace Siren\Collaborators\Core\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Collaborators\Core\Models\Collaborator;

/**
 * Says whether a collaborator can still take part in the program.
 *
 * A collaborator in the trash has status `deleted`. The row is still there so
 * it can be restored, but nothing new should be credited or paid to it until
 * it is. A collaborator that was permanently deleted has no row at all. Both
 * count as "gone" here, because both must be left out of new conversions, new
 * payouts and distribution shares.
 *
 * An inactive, pending or rejected collaborator is not gone. Those statuses
 * have their own rules elsewhere.
 *
 * It also says whether a collaborator may be paid now ({@see mayBePaidNow()}),
 * which every payout check asks. A person on their way in, whose email isn't
 * confirmed, who waits for review or who was invited and hasn't accepted, is
 * not paid until they are active. What they are owed stays owed, and the
 * next payout after they become active pays it. A person in the trash is not
 * paid either, as before. Nor is a person turned away before they were ever
 * active ({@see isTurnedAwayBeforeEverActive()}): what they earned on their
 * way in is cancelled, and this check refuses it until then, so no payout
 * run, preview or send pays it however late the cancel runs, or if it
 * fails. A never active person who is inactive without being turned away,
 * such as one restored from the trash, waits as a person on their way in
 * does. Everyone else is paid what they are owed, an inactive or rejected
 * person who has been active included. The answer reads the status and the
 * facts {@see CollaboratorActiveHistory} keeps, never a program, a currency
 * or how the person was made.
 *
 * And it says whether a collaborator earns ({@see earns()}): an active
 * person and a person on their way in do, an inactive or rejected person
 * and the trash do not. Every place that decides whether a visit, a coupon,
 * a sale, a renewal, a team layer, a pool share, a custom event or a
 * product owner's share earns asks it.
 */
class CollaboratorAvailabilityService
{
    /**
     * The status a collaborator has while it sits in the trash.
     */
    public const TRASHED = 'deleted';

    /**
     * The statuses of a person on their way in: their email isn't confirmed
     * yet, they wait for review, or they were invited and haven't accepted.
     */
    public const ON_THEIR_WAY_IN = ['unvalidated', 'pending', Collaborator::INVITED];

    /**
     * The statuses that earn: active, and every status of a person on their
     * way in, who earns now and is paid once they are active.
     */
    public const EARNS = ['active', ...self::ON_THEIR_WAY_IN];

    /** Not paid now, because the collaborator is in the trash or no longer exists. */
    public const NOT_PAID_GONE = 'gone';

    /** Not paid now, because the collaborator is on their way in and isn't active yet. */
    public const NOT_PAID_NOT_YET_ACTIVE = 'not_yet_active';

    /** Not paid, because the collaborator was turned away before they were ever active. */
    public const NOT_PAID_TURNED_AWAY = 'turned_away_before_active';

    /** The statuses of a person switched off or turned away. */
    public const TURNED_AWAY = ['inactive', 'rejected'];

    protected CollaboratorDatastore $collaborators;

    public function __construct(CollaboratorDatastore $collaborators, protected CollaboratorActiveHistory $history)
    {
        $this->collaborators = $collaborators;
    }

    /**
     * True when the collaborator is in the trash or no longer exists.
     *
     * @throws DatastoreErrorException
     */
    public function isGone(int $collaboratorId): bool
    {
        try {
            $collaborator = $this->collaborators->find($collaboratorId);
        } catch (RecordNotFoundException $e) {
            return true;
        }

        return !$collaborator instanceof Collaborator || $collaborator->getStatus() === self::TRASHED;
    }

    /**
     * True when the status is one of a person on their way in.
     */
    public static function isOnTheirWayIn(?string $status): bool
    {
        return in_array($status, self::ON_THEIR_WAY_IN, true);
    }

    /**
     * True when a collaborator with this status earns.
     */
    public static function earns(?string $status): bool
    {
        return in_array($status, self::EARNS, true);
    }

    /**
     * Why the collaborator may not be paid now, or null when they may.
     *
     * @return self::NOT_PAID_*|null
     * @throws DatastoreErrorException
     */
    public function whyNotPaidNow(int $collaboratorId): ?string
    {
        return $this->notPaidNow([$collaboratorId])[$collaboratorId] ?? null;
    }

    /**
     * Whether the person is switched off or turned away now, was turned away
     * from their way in, and has never been active
     * ({@see CollaboratorActiveHistory::turnedAwayBeforeActive()}). What they
     * earned on their way in is cancelled, and nothing of theirs is paid or
     * given a share.
     *
     * @throws DatastoreErrorException
     */
    public function isTurnedAwayBeforeEverActive(int $collaboratorId): bool
    {
        try {
            $collaborator = $this->collaborators->find($collaboratorId);
        } catch (RecordNotFoundException $e) {
            return false;
        }

        return $collaborator instanceof Collaborator
            && in_array($collaborator->getStatus(), self::TURNED_AWAY, true)
            && $this->history->turnedAwayBeforeActive($collaborator->getId());
    }

    /**
     * May this collaborator be paid now? Every payout check asks this.
     *
     * @throws DatastoreErrorException
     */
    public function mayBePaidNow(int $collaboratorId): bool
    {
        return $this->whyNotPaidNow($collaboratorId) === null;
    }

    /**
     * The collaborators from the list who may not be paid now, each with why.
     * Each id is read once, and the facts of the inactive and rejected ones
     * are read together, a page at a time
     * ({@see CollaboratorActiveHistory::neverActiveStatesOf()}).
     *
     * @param int[] $collaboratorIds
     * @return array<int, self::NOT_PAID_*>
     * @throws DatastoreErrorException
     */
    public function notPaidNow(array $collaboratorIds): array
    {
        $notPaid = [];
        $switchedOff = [];
        foreach (array_unique(array_map('intval', $collaboratorIds)) as $collaboratorId) {
            try {
                $collaborator = $this->collaborators->find($collaboratorId);
            } catch (RecordNotFoundException $e) {
                $collaborator = null;
            }

            if (!$collaborator instanceof Collaborator || $collaborator->getStatus() === self::TRASHED) {
                $notPaid[$collaboratorId] = self::NOT_PAID_GONE;
            } elseif (self::isOnTheirWayIn($collaborator->getStatus())) {
                $notPaid[$collaboratorId] = self::NOT_PAID_NOT_YET_ACTIVE;
            } elseif (in_array($collaborator->getStatus(), self::TURNED_AWAY, true)) {
                $switchedOff[] = $collaboratorId;
            }
        }

        // Inactive or rejected and never active. Turned away, what they
        // earned is cancelled. Otherwise, as after a restore from the trash,
        // it waits until they are active.
        foreach ($this->history->neverActiveStatesOf($switchedOff) as $collaboratorId => $turnedAway) {
            $notPaid[$collaboratorId] = $turnedAway ? self::NOT_PAID_TURNED_AWAY : self::NOT_PAID_NOT_YET_ACTIVE;
        }

        return $notPaid;
    }

    /**
     * Returns the ids from the list that are in the trash or no longer exist.
     *
     * Each id is looked up once, so a caller walking many records for the
     * same few collaborators does not repeat the read.
     *
     * @param int[] $collaboratorIds
     * @return int[]
     * @throws DatastoreErrorException
     */
    public function filterGone(array $collaboratorIds): array
    {
        $gone = [];
        foreach (array_unique(array_map('intval', $collaboratorIds)) as $collaboratorId) {
            if ($this->isGone($collaboratorId)) {
                $gone[] = $collaboratorId;
            }
        }

        return $gone;
    }
}
