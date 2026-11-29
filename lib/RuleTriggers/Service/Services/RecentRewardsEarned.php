<?php

namespace Siren\RuleTriggers\Service\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasWhere;
use Siren\Vendor\PHPNomad\Di\Exceptions\DiException;
use Siren\Vendor\PHPNomad\Di\Interfaces\InstanceProvider;
use Siren\Conversions\Core\Datastores\Conversion\Interfaces\ConversionDatastore;
use Siren\Conversions\Core\Models\Conversion;
use Siren\Core\Support\ShippedCode;
use Siren\Engagements\Core\Datastores\Engagement\Interfaces\EngagementDatastore;
use Siren\Engagements\Core\Models\Engagement;
use Siren\Obligations\Core\Datastores\Obligation\Interfaces\ObligationDatastore;
use Siren\Obligations\Core\Events\RewardEarned;
use Siren\Obligations\Core\Interfaces\ObligationProperties;
use Siren\Obligations\Core\Models\Obligation;
use Siren\RuleTriggers\Core\Enums\CoreRuleTriggerIds;
use Siren\RuleTriggers\Core\Interfaces\RecentRuleTriggerEvents;
use Siren\Transactions\Core\Datastores\Transaction\Interfaces\TransactionDatastore;
use Siren\Transactions\Core\Models\Transaction;

/**
 * Rebuilds the recent {@see \Siren\Obligations\Core\Events\RewardEarned}
 * events of the reward earned trigger from the org's rewards (RB3-B5).
 *
 * One event per collaborator per sale, holding that sale's rewards to them
 * with each reward's conversion, the sale's transaction and the property
 * every reward belongs to, as {@see \Siren\Obligations\Core\Services\RewardEarnedAnnouncer}
 * raises it. One event per collaborator per distribution for a share. A
 * happening's time is its earliest reward's created date, and a happening
 * counts when that date falls in the window.
 *
 * It leaves out every reward the announcer never announces as earned, so a
 * rebuilt event holds exactly the rewards the live one held:
 * - a reward of value 0 or less, such as one a merchant entered by hand,
 * - a reward held for review, which the announcer reports to admins as held
 *   and never as earned,
 * - a deleted reward, and every reward of a test sale, since the live trigger
 *   never fires for a test sale.
 * A happening left with no rewards is no happening. Each field of a rebuilt
 * event (`collaboratorId`, the obligations, `conversionIds`,
 * `transactionId`, `opportunityId`, `distributionId`, `propertyId`) equals
 * the one the announcer broadcast for the same happening.
 *
 * Reads go through the obligation and conversion datastores, which are
 * tenant scoped on Siren Cloud, so this class adds no org filter of its own.
 * They also honor the store read scope: for a member limited to some stores,
 * the datastores read only rewards stamped with one of those stores, so the
 * count holds only what that member could read in the rewards list. A raw
 * query or a join would skip both scopes, so the source never uses one.
 *
 * `since()` is newest first and returns at most `$limit` happenings, never
 * reward rows. `capped` is true when an older happening in the window was
 * left out.
 *
 * How a happening is found (N1150). Rewards are read newest first by id,
 * which is creation order, in pages, and grouped the way the announcer
 * groups them: a reward with an allocation belongs to that allocation's
 * distribution, and any other belongs to its conversion's sale, named by the
 * transaction, or by the engagement's opportunity when the conversion has no
 * transaction. A reward with none of these is a happening on its own, since
 * its conversion may be one the caller's store read scope hides while the
 * reward itself shows (N1151). A sale's `opportunityId` is its transaction's. Reading stops after a page
 * brings the happenings past the limit, so a happening whose rewards were
 * issued far apart in id order, and straddle that page, may hold only the
 * rewards read. One sale's rewards are issued in one request, so in practice
 * they sit together.
 *
 * The extra constructor arguments after the two datastores are optional so a
 * test can build the class with the two it needs. The container supplies all
 * of them. Without them the fields they fill stay null (a transaction, an
 * opportunity, a distribution, a property) and no sale is known as a test.
 *
 * Contract (RB3-B5): RecentRuleTriggerMatchesFlowTest.
 */
class RecentRewardsEarned implements RecentRuleTriggerEvents
{
    /** How many rewards one read takes. */
    protected const PAGE = 200;

    /**
     * The datastore that reads a share's allocations. Only the editions that
     * ship distributions have it, and the Lite build strips lib/Distributions
     * (bin/build.php), so it is named here and asked of the container, never
     * imported or taken as a constructor parameter, as StoredRuleTriggerRecords
     * does for its optional stores.
     */
    public const ALLOCATIONS = 'Siren\\Distributions\\Core\\Datastores\\Allocation\\Interfaces\\AllocationDatastore';

    public function __construct(
        protected ObligationDatastore $obligations,
        protected ConversionDatastore $conversions,
        protected ?TransactionDatastore $transactions = null,
        protected ?InstanceProvider $container = null,
        protected ?EngagementDatastore $engagements = null,
        protected ?ObligationProperties $properties = null
    ) {
    }

    public function getTriggerId(): string
    {
        return CoreRuleTriggerIds::REWARD_EARNED;
    }

    public function getNoun(int $count): string
    {
        return $count === 1 ? 'reward' : 'rewards';
    }

    /**
     * @throws DatastoreErrorException
     */
    public function since(\DateTimeImmutable $since, int $limit): array
    {
        /** @var array<string, array{at: \DateTimeInterface, collaboratorId: int, rewards: list<Obligation>, conversionIds: array<int, int>, transactionId: ?int, opportunityId: ?int, distributionId: ?int}> $happenings */
        $happenings = [];
        $before = null;

        do {
            $conditions = [['column' => 'dateCreated', 'operator' => '>=', 'value' => $since->format('Y-m-d H:i:s')]];

            if ($before !== null) {
                $conditions[] = ['column' => 'id', 'operator' => '<', 'value' => $before];
            }

            /** @var list<Obligation> $page */
            $page = $this->obligations->andWhere($conditions, static::PAGE, null, 'id', 'DESC');

            if ($page === []) {
                break;
            }

            $before = (int) end($page)->getId();
            $this->group($happenings, $page);
        } while (count($page) === static::PAGE && count($happenings) <= $limit);

        uasort($happenings, static fn(array $a, array $b): int => $b['at'] <=> $a['at']);
        $capped = count($happenings) > $limit;
        $events = [];

        foreach (array_slice($happenings, 0, $limit) as $happening) {
            // A happening's rewards read in id order, as the announcer lists them.
            usort($happening['rewards'], static fn(Obligation $a, Obligation $b): int => $a->getId() <=> $b->getId());
            $events[] = new RewardEarned(
                $happening['collaboratorId'],
                $happening['rewards'],
                $happening['conversionIds'],
                $happening['transactionId'],
                $happening['opportunityId'],
                $happening['distributionId'],
                $this->propertyOf($happening['rewards'])
            );
        }

        return ['events' => $events, 'capped' => $capped];
    }

    /**
     * Adds the announced rewards of a page to the happenings.
     *
     * @param array<string, array{at: \DateTimeInterface, collaboratorId: int, rewards: list<Obligation>, conversionIds: array<int, int>, transactionId: ?int, opportunityId: ?int, distributionId: ?int}> $happenings
     * @param list<Obligation> $page
     * @throws DatastoreErrorException
     */
    protected function group(array &$happenings, array $page): void
    {
        $announced = array_values(array_filter(
            $page,
            static fn(Obligation $reward): bool => $reward->getValue() > 0 && !$reward->isHeldForReview() && !$reward->isFromTestSale()
        ));

        if ($announced === []) {
            return;
        }

        $ids = array_map(static fn(Obligation $reward): int => (int) $reward->getId(), $announced);
        $distributions = $this->distributionsOf($ids);
        $conversions = $this->conversionsOf($ids);
        $sales = $this->salesOf($conversions);
        $opportunities = $this->opportunitiesOf($conversions, $sales);

        foreach ($announced as $reward) {
            $id = (int) $reward->getId();
            $conversion = $conversions[$id] ?? null;
            $transactionId = $conversion?->getTransactionId();
            $sale = $transactionId === null ? null : ($sales[$transactionId] ?? null);
            $distributionId = $distributions[$id] ?? null;
            $opportunityId = null;

            if ($sale?->isTest()) {
                continue;
            }

            if ($distributionId !== null) {
                $key = 'distribution:' . $distributionId . ':' . $reward->getCollaboratorId();
                $transactionId = null;
            } elseif ($transactionId !== null && $transactionId > 0) {
                $opportunityId = $sale?->getOpportunityId();
                $key = 'transaction:' . $transactionId . ':' . $reward->getCollaboratorId();
            } else {
                $opportunityId = $conversion === null ? null : ($opportunities[$conversion->getEngagementId()] ?? null);
                $transactionId = null;

                // No sale, distribution or opportunity to group by: the reward is
                // a happening on its own (N1151).
                $key = $opportunityId === null
                    ? 'reward:' . $id
                    : 'opportunity:' . $opportunityId . ':' . $reward->getCollaboratorId();
            }

            $happenings[$key] ??= [
                'at' => $reward->getCreatedDate(),
                'collaboratorId' => $reward->getCollaboratorId(),
                'rewards' => [],
                'conversionIds' => [],
                'transactionId' => $transactionId,
                'opportunityId' => $opportunityId,
                'distributionId' => $distributionId,
            ];
            $happenings[$key]['rewards'][] = $reward;

            if ($distributionId === null && $conversion !== null) {
                $happenings[$key]['conversionIds'][$id] = (int) $conversion->getId();
            }

            if ($reward->getCreatedDate() < $happenings[$key]['at']) {
                $happenings[$key]['at'] = $reward->getCreatedDate();
            }
        }

    }

    /**
     * The distribution behind each reward that is a share.
     *
     * @param list<int> $obligationIds
     * @return array<int, int> Distribution id by obligation id.
     * @throws DatastoreErrorException
     */
    protected function distributionsOf(array $obligationIds): array
    {
        $allocations = $this->allocationStore();

        if ($allocations === null) {
            return [];
        }

        $found = [];

        /** @var \Siren\Distributions\Core\Models\Allocation $allocation */
        foreach ($allocations->andWhere([['column' => 'obligationId', 'operator' => 'IN', 'value' => $obligationIds]]) as $allocation) {
            $found[$allocation->getObligationId()] = $allocation->getDistributionId();
        }

        return $found;
    }

    /**
     * The allocation datastore, or null when this build doesn't ship it, the
     * container can't give it, or no container was given.
     */
    protected function allocationStore(): ?DatastoreHasWhere
    {
        if ($this->container === null || !ShippedCode::has(self::ALLOCATIONS)) {
            return null;
        }

        try {
            /** @var class-string $interface */
            $interface = self::ALLOCATIONS;
            // Asked by name on purpose: a constructor parameter would fail to
            // build where the build strips the type.
            // @phpstan-ignore phpnomad.di.serviceLocator
            $store = $this->container->get($interface);
        } catch (DiException) {
            return null;
        }

        return $store instanceof DatastoreHasWhere ? $store : null;
    }

    /**
     * The conversion behind each reward. A reward several conversions share
     * takes the latest, as the announcer's gathering does.
     *
     * @param list<int> $obligationIds
     * @return array<int, Conversion> By obligation id.
     * @throws DatastoreErrorException
     */
    protected function conversionsOf(array $obligationIds): array
    {
        $found = [];

        /** @var Conversion $conversion */
        foreach ($this->conversions->andWhere([['column' => 'obligationId', 'operator' => 'IN', 'value' => $obligationIds]], null, null, 'id', 'ASC') as $conversion) {
            $found[(int) $conversion->getObligationId()] = $conversion;
        }

        return $found;
    }

    /**
     * The sales the conversions were on.
     *
     * @param array<int, Conversion> $conversions
     * @return array<int, Transaction> By transaction id.
     * @throws DatastoreErrorException
     */
    protected function salesOf(array $conversions): array
    {
        $ids = array_values(array_unique(array_filter(
            array_map(static fn(Conversion $conversion): ?int => $conversion->getTransactionId(), $conversions),
            static fn(?int $id): bool => $id !== null && $id > 0
        )));

        if ($this->transactions === null || $ids === []) {
            return [];
        }

        $found = [];

        /** @var Transaction $sale */
        foreach ($this->transactions->andWhere([['column' => 'id', 'operator' => 'IN', 'value' => $ids]]) as $sale) {
            $found[(int) $sale->getId()] = $sale;
        }

        return $found;
    }

    /**
     * The opportunity of each engagement behind a conversion that has no
     * sale, such as a lead's.
     *
     * @param array<int, Conversion> $conversions
     * @param array<int, Transaction> $sales
     * @return array<int, int> Opportunity id by engagement id.
     * @throws DatastoreErrorException
     */
    protected function opportunitiesOf(array $conversions, array $sales): array
    {
        $ids = [];

        foreach ($conversions as $conversion) {
            $transactionId = $conversion->getTransactionId();

            if ($transactionId === null || $transactionId <= 0 || !isset($sales[$transactionId])) {
                $ids[$conversion->getEngagementId()] = $conversion->getEngagementId();
            }
        }

        if ($this->engagements === null || $ids === []) {
            return [];
        }

        $found = [];

        /** @var Engagement $engagement */
        foreach ($this->engagements->andWhere([['column' => 'id', 'operator' => 'IN', 'value' => array_values($ids)]]) as $engagement) {
            $found[(int) $engagement->getId()] = $engagement->getOpportunityId();
        }

        return $found;
    }

    /**
     * The property every reward belongs to, as the announcer names it. A
     * property that can't be read leaves the rewards with none.
     *
     * @param list<Obligation> $rewards
     */
    protected function propertyOf(array $rewards): ?int
    {
        if ($this->properties === null) {
            return null;
        }

        try {
            return $this->properties->sharedBy(array_map(static fn(Obligation $reward): int => (int) $reward->getId(), $rewards));
        } catch (DatastoreErrorException $e) {
            return null;
        }
    }
}
