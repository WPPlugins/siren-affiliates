<?php

namespace Siren\Obligations\Core\Services;

use DateTimeInterface;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Collaborators\Core\Interfaces\ApprovedAtDates;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Collaborators\Core\Services\CollaboratorActiveHistory;
use Siren\Collaborators\Core\Services\CollaboratorAvailabilityService;
use Siren\Fulfillments\Core\Datastores\Payout\Interfaces\PayoutDatastore;
use Siren\Obligations\Core\Datastores\Obligation\Interfaces\ObligationDatastore;
use Siren\Utilities\Core\Interfaces\MomentLedger;

/**
 * Records, once, what Siren knows of each collaborator who was there before
 * it began keeping the facts {@see CollaboratorActiveHistory} reads.
 *
 * A person shows a sign of having been active when they are active or
 * inactive as this runs, ever had a payout, hold a reward of any status,
 * are recorded as active already, or carry the date they first became
 * active ({@see ApprovedAtDates}, kept on Plus and up and on Siren Cloud).
 * Before a person on their way in could earn, only active people earned, so
 * a reward from then was earned while they were active. Each such person is
 * recorded as having been active.
 *
 * A person on their way in as this runs (`unvalidated`, `pending`,
 * `invited`) with none of those signs is recorded as having joined on their
 * way in, as a person who signs up after the update is. So an applicant who
 * waited through the update, earns after it and is then turned away has what
 * they earned cancelled, by the same rule as anyone who joins later. A
 * person rejected or in the trash with no sign is left as they are.
 *
 * Any doubt pays: one sign is enough to count as having been active, and a
 * person with both facts reads as having been active. A person who already
 * carries the joined fact was recorded when their record was made, or by an
 * earlier run, so this leaves them as they are. A reward they earned since
 * is no sign that they were active.
 *
 * WordPress runs it as an upgrade routine
 * ({@see \Siren\Obligations\Database\Service\UpgradeRoutines\RecordCollaboratorsActiveBeforeEarning}),
 * and Siren Cloud runs it once for each organization on boot
 * ({@see \Siren\SaaS\Database\RecordCollaboratorsActiveBeforeEarning}). Each
 * fact is kept once, so running it again records nothing new.
 */
class EarlierActiveCollaborators
{
    /** The most collaborators one read takes. */
    public const PAGE = 200;

    /** The statuses that show a person has been active. */
    public const ACTIVE_OR_INACTIVE = ['active', 'inactive'];

    public function __construct(
        protected CollaboratorDatastore $collaborators,
        protected PayoutDatastore $payouts,
        protected ObligationDatastore $obligations,
        protected MomentLedger $moments,
        protected ApprovedAtDates $approvals
    ) {
    }

    /**
     * Records the facts for every collaborator who counts, page by page.
     *
     * @param DateTimeInterface|null $createdBefore Only collaborators made before this moment, or all of them.
     * @return int How many facts were recorded for the first time.
     * @throws DatastoreErrorException
     */
    public function record(?DateTimeInterface $createdBefore = null): int
    {
        $recorded = 0;
        $afterId = 0;

        do {
            $where = [['column' => 'id', 'operator' => '>', 'value' => $afterId]];

            if ($createdBefore !== null) {
                $where[] = ['column' => 'dateCreated', 'operator' => '<', 'value' => gmdate('Y-m-d H:i:s', $createdBefore->getTimestamp())];
            }

            /** @var list<Collaborator> $page */
            $page = $this->collaborators->andWhere($where, self::PAGE, null, 'id', 'ASC');

            $recorded += count($this->moments->firstOf($this->keysFor($page)));
            $last = end($page);
            $afterId = $last instanceof Collaborator ? $last->getId() : $afterId;
        } while (count($page) === self::PAGE);

        return $recorded;
    }

    /**
     * The fact to record for each collaborator of a page who counts.
     *
     * @param list<Collaborator> $page
     * @return list<string>
     * @throws DatastoreErrorException
     */
    protected function keysFor(array $page): array
    {
        if ($page === []) {
            return [];
        }

        $ids = array_map(static fn(Collaborator $collaborator): int => $collaborator->getId(), $page);
        $known = [];
        foreach ($ids as $id) {
            $known[] = CollaboratorActiveHistory::key($id);
            $known[] = CollaboratorActiveHistory::joinedOnTheWayInKey($id);
        }
        $known = array_flip($this->moments->recordedOf($known));
        $approved = $this->approvals->approvedOf($ids);

        $keys = [];
        foreach ($page as $collaborator) {
            $id = $collaborator->getId();

            // Recorded as they joined, or by an earlier run.
            if (isset($known[CollaboratorActiveHistory::joinedOnTheWayInKey($id)])) {
                continue;
            }

            if (
                in_array($collaborator->getStatus(), self::ACTIVE_OR_INACTIVE, true)
                || isset($known[CollaboratorActiveHistory::key($id)])
                || isset($approved[$id])
                || $this->hasEarnedOrBeenPaid($id)
            ) {
                $keys[] = CollaboratorActiveHistory::key($id);
            } elseif (CollaboratorAvailabilityService::isOnTheirWayIn($collaborator->getStatus())) {
                $keys[] = CollaboratorActiveHistory::joinedOnTheWayInKey($id);
            }
        }

        return $keys;
    }

    /**
     * @throws DatastoreErrorException
     */
    protected function hasEarnedOrBeenPaid(int $collaboratorId): bool
    {
        $whose = [['column' => 'collaboratorId', 'operator' => '=', 'value' => $collaboratorId]];

        return $this->payouts->andWhere($whose, 1) !== [] || $this->obligations->andWhere($whose, 1) !== [];
    }
}
