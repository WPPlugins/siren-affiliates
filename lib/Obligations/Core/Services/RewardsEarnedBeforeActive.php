<?php

namespace Siren\Obligations\Core\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Collaborators\Core\Services\CollaboratorActiveHistory;
use Siren\Collaborators\Core\Services\CollaboratorAvailabilityService;
use Siren\Obligations\Core\Datastores\Obligation\Interfaces\ObligationDatastore;
use Siren\Obligations\Core\Enums\ObligationStatuses;
use Siren\Obligations\Core\Events\ObligationStatusChanged;
use Siren\Obligations\Core\Models\Obligation;
use Siren\Utilities\Core\Interfaces\MomentLedger;

/**
 * The rewards a person earned while on their way in, and what happens to
 * them when that person is turned away before they were ever active.
 *
 * A person whose email isn't confirmed, who waits for review or who was
 * invited earns like anyone and is paid once they are active. A reward made
 * for them while their status is one of those is remembered, once, in the
 * moment ledger under `reward-earned-before-active:{id}`
 * ({@see \Siren\Obligations\Service\Listeners\RememberRewardEarnedBeforeActive}).
 *
 * When such a person becomes inactive or rejected without ever having been
 * active, those rewards are cancelled the way any reward is rejected: the
 * status becomes `rejected` and the change is announced, with the reason
 * {@see ObligationStatusChanged::WHY_COLLABORATOR_NEVER_ACTIVE}, so the
 * reward's activity reads "Cancelled because {name} was never made active."
 * Only `draft` and `approved` rewards are touched, every one of them, marked
 * or not, since a person never active earned nothing while active. A reward
 * that is in a payout, paid or already rejected keeps its status.
 *
 * "Never active" is the one answer the payout check reads too
 * ({@see CollaboratorAvailabilityService::isTurnedAwayBeforeEverActive()}):
 * the person joined on their way in and was never recorded as active
 * ({@see CollaboratorActiveHistory::neverActive()}). So the payout step
 * refuses what such a person earned from the moment they are turned away,
 * and this cancel only tidies the rewards, however late it runs. A person
 * who was active, set back to pending and later made inactive has been
 * active, and nothing of theirs is cancelled. A person from before Siren kept
 * these facts never has the joined fact unless the one-time step found them
 * on their way in with no reward and no payout
 * ({@see EarlierActiveCollaborators}), so anything they hold was earned
 * after it.
 *
 * A permanent delete or an erasure of a person who has never been active
 * goes ahead without counting those rewards as owed, and cancels them once
 * it is done ({@see cancelOnDeletion()}). Their rewards would otherwise wait
 * for an account that never comes, and block the delete as money owed.
 *
 * The work runs in pages, so a person with a thousand rewards is done in
 * several short passes of the job queue
 * ({@see \Siren\Obligations\Service\Executors\CancelRewardsEarnedBeforeActiveJobExecutor}).
 * Running it twice cancels nothing twice.
 */
class RewardsEarnedBeforeActive
{
    /** The most rewards one pass reads. */
    public const PAGE = 200;

    /** The statuses of a person turned away or switched off. */
    public const TURNED_AWAY = CollaboratorAvailabilityService::TURNED_AWAY;

    /** The statuses a cancelled reward may hold before it is cancelled. */
    private const CANCELLABLE = [ObligationStatuses::Draft, ObligationStatuses::Approved];

    public function __construct(
        protected MomentLedger $moments,
        protected CollaboratorDatastore $collaborators,
        protected CollaboratorAvailabilityService $availability,
        protected ObligationDatastore $obligations,
        protected ObligationStatusBroadcaster $broadcaster,
        protected CollaboratorActiveHistory $history
    ) {
    }

    /**
     * Remembers the reward as earned before its collaborator was active,
     * when they are on their way in now.
     *
     * @throws DatastoreErrorException
     */
    public function rememberIfEarnedBeforeActive(Obligation $obligation): void
    {
        $collaborator = $this->collaborator($obligation->getCollaboratorId());

        if ($collaborator !== null && CollaboratorAvailabilityService::isOnTheirWayIn($collaborator->getStatus())) {
            $this->moments->first(self::key($obligation->getId()));
        }
    }

    /**
     * Whether the person is turned away or switched off now and has never
     * been active, so what they earned on their way in is cancelled.
     *
     * @throws DatastoreErrorException
     */
    public function isTurnedAwayBeforeEverActive(int $collaboratorId): bool
    {
        return $this->availability->isTurnedAwayBeforeEverActive($collaboratorId);
    }

    /**
     * Cancels one page of the draft and approved rewards of a person turned
     * away before they were ever active, from the reward after `$afterId`
     * on. Every one of them is taken, marked as earned on their way in or
     * not, since such a person was never active to earn one: a reward whose
     * mark failed to write is cancelled too.
     *
     * @return int|null The last reward id read, for the next page, or null when there is none.
     * @throws DatastoreErrorException
     */
    public function cancelPage(int $collaboratorId, int $afterId = 0): ?int
    {
        if (!$this->isTurnedAwayBeforeEverActive($collaboratorId)) {
            return null;
        }

        [$page, $next] = $this->page($collaboratorId, $afterId);

        foreach ($page as $obligation) {
            if (in_array($obligation->getStatus(), self::CANCELLABLE, true)) {
                $this->cancel($obligation);
            }
        }

        return $next;
    }

    /**
     * How many of the person's open rewards a permanent delete or an erasure
     * would cancel first: the ones they earned on their way in, when they
     * have never been active ({@see CollaboratorActiveHistory::neverActive()}).
     * The deletion guard does not count these as money owed.
     *
     * @throws DatastoreErrorException
     */
    public function countCancelledOnDeletion(int $collaboratorId): int
    {
        if (!$this->history->neverActive($collaboratorId)) {
            return 0;
        }

        $count = 0;
        $afterId = 0;
        do {
            [$marked, $afterId] = $this->markedPage($collaboratorId, $afterId);
            $count += count($marked);
        } while ($afterId !== null);

        return $count;
    }

    /**
     * Cancels every open reward a person who has never been active earned
     * on their way in, once a permanent delete or an erasure of them is
     * done, by the cancel a turn-away uses. A person who has been active keeps
     * theirs, and the deletion guard refuses while they are owed.
     *
     * @return int How many rewards were cancelled.
     * @throws DatastoreErrorException
     */
    public function cancelOnDeletion(int $collaboratorId): int
    {
        if (!$this->history->neverActive($collaboratorId)) {
            return 0;
        }

        $count = 0;
        $afterId = 0;
        do {
            [$marked, $afterId] = $this->markedPage($collaboratorId, $afterId);
            foreach ($marked as $obligation) {
                $this->cancel($obligation);
            }
            $count += count($marked);
        } while ($afterId !== null);

        return $count;
    }

    /**
     * One page of the person's rewards from the one after `$afterId` on:
     * the open ones marked as earned before they were active, and the last
     * id read when another page may follow.
     *
     * @return array{0: list<Obligation>, 1: int|null}
     * @throws DatastoreErrorException
     */
    protected function markedPage(int $collaboratorId, int $afterId): array
    {
        [$page, $next] = $this->page($collaboratorId, $afterId);

        if ($page === []) {
            return [[], null];
        }

        $cancellable = [];
        foreach ($page as $obligation) {
            if (in_array($obligation->getStatus(), self::CANCELLABLE, true)) {
                $cancellable[self::key($obligation->getId())] = $obligation;
            }
        }

        $marked = $cancellable === []
            ? []
            : array_map(fn(string $key): Obligation => $cancellable[$key], $this->moments->recordedOf(array_keys($cancellable)));

        return [$marked, $next];
    }

    /**
     * One page of the person's rewards from the one after `$afterId` on, and
     * the last id read when another page may follow.
     *
     * @return array{0: list<Obligation>, 1: int|null}
     * @throws DatastoreErrorException
     */
    protected function page(int $collaboratorId, int $afterId): array
    {
        /** @var list<Obligation> $page */
        $page = $this->obligations->andWhere([
            ['column' => 'collaboratorId', 'operator' => '=', 'value' => $collaboratorId],
            ['column' => 'id', 'operator' => '>', 'value' => $afterId],
        ], self::PAGE, null, 'id', 'ASC');

        $last = end($page);

        return [$page, $last instanceof Obligation && count($page) === self::PAGE ? $last->getId() : null];
    }

    /**
     * @throws DatastoreErrorException
     */
    protected function cancel(Obligation $obligation): void
    {
        $previous = $obligation->getStatus();
        $this->obligations->update($obligation->getId(), ['status' => ObligationStatuses::Rejected]);
        $this->broadcaster->broadcastIfChanged(
            $obligation->getId(),
            ObligationStatuses::Rejected,
            $previous,
            null,
            ObligationStatusChanged::WHY_COLLABORATOR_NEVER_ACTIVE
        );
    }

    /**
     * @throws DatastoreErrorException
     */
    protected function collaborator(int $collaboratorId): ?Collaborator
    {
        try {
            $collaborator = $this->collaborators->find($collaboratorId);
        } catch (RecordNotFoundException) {
            return null;
        }

        return $collaborator instanceof Collaborator ? $collaborator : null;
    }

    public static function key(int $obligationId): string
    {
        return 'reward-earned-before-active:' . $obligationId;
    }
}
