<?php

namespace Siren\RuleTriggers\Service\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Di\Exceptions\DiException;
use Siren\Vendor\PHPNomad\Di\Interfaces\InstanceProvider;
use Siren\Commerce\Helpers\MoneyMath;
use Siren\Conversions\Core\Datastores\Conversion\Interfaces\ConversionDatastore;
use Siren\Conversions\Core\Models\Conversion;
use Siren\Core\Support\ShippedCode;
use Siren\Customers\Core\Datastores\CustomerTransaction\Interfaces\CustomerTransactionDatastore;
use Siren\Customers\Core\Models\CustomerTransaction;
use Siren\Distributions\Core\Datastores\Distribution\Interfaces\DistributionDatastore;
use Siren\Distributions\Core\Models\Distribution;
use Siren\Obligations\Core\Datastores\Obligation\Interfaces\ObligationDatastore;
use Siren\Obligations\Core\Enums\ObligationStatuses;
use Siren\Obligations\Core\Models\Obligation;
use Siren\RuleTriggers\Core\Interfaces\RuleTriggerActivityFacts;
use Siren\Transactions\Core\Datastores\TransactionDetail\Interfaces\TransactionDetailDatastore;
use Siren\Transactions\Core\Models\TransactionDetail;

/**
 * Reads the activity facts through the org's own datastores.
 *
 * Contract: each method as {@see RuleTriggerActivityFacts} says.
 *
 * Like {@see StoredRuleTriggerRecords}, it names no datastore in its
 * constructor that an edition leaves out. It asks the container by name on
 * first need, behind {@see \Siren\Core\Support\ShippedCode::has()}, for the
 * customer transactions, the transaction details, the obligations, the
 * conversions, the transactions and the distributions, so the class builds
 * on Lite, which ships no distributions.
 *
 * Only a datastore this build doesn't ship reads as nothing found, with
 * nothing logged, since an edition without a module is the designed case. A
 * datastore the build has that fails to read throws
 * {@see \PHPNomad\Datastore\Exceptions\DatastoreErrorException} to the
 * caller, and nothing here catches it. A milestone that read a failure as
 * "earned nothing before" would fire on the wrong reward.
 *
 * A line stored with no quantity holds 0, since a sale that names none
 * persists none, and counts as one unit, as the amount check on a saved
 * transaction counts it.
 *
 * The three "before" reads take the collaborator's rewards created before
 * the cutoff, newest first, {@see PAGE} at a time, and stop at the answer or
 * at a short page. Time is kept to the second, so a reward created in the
 * cutoff's own second counts as before when its id is lower than every
 * reward left out, which is what separates two sales stored back to back.
 */
class StoredRuleTriggerActivityFacts implements RuleTriggerActivityFacts
{
    /** How many rewards one read of the paged methods takes. */
    public const PAGE = 100;

    /** @var array<string, object|null> The stores already asked for, null for one this build lacks. */
    private array $stores = [];

    public function __construct(protected InstanceProvider $container)
    {
    }

    /** @inheritDoc */
    public function customerIdOfTransaction(int $transactionId): ?int
    {
        /** @var CustomerTransactionDatastore|null $links */
        $links = $this->store(CustomerTransactionDatastore::class);

        if ($links === null) {
            return null;
        }

        /** @var CustomerTransaction[] $found */
        $found = $links->andWhere([['column' => 'transactionId', 'operator' => '=', 'value' => $transactionId]], 1);

        return $found === [] ? null : $found[0]->getCustomerId();
    }

    /** @inheritDoc */
    public function saleTotals(int $transactionId): array
    {
        /** @var TransactionDetailDatastore|null $lines */
        $lines = $this->store(TransactionDetailDatastore::class);

        if ($lines === null) {
            return [];
        }

        $totals = [];

        /** @var TransactionDetail[] $details */
        $details = $lines->andWhere([['column' => 'transactionId', 'operator' => '=', 'value' => $transactionId]]);

        foreach ($details as $detail) {
            $currency = strtoupper($detail->getValue()->getCurrency()->getId());
            $totals[$currency] = MoneyMath::add(
                $totals[$currency] ?? 0,
                MoneyMath::lineTotal($detail->getValue()->getValue(), max(1, $detail->getQuantity()))
            );
        }

        return $totals;
    }

    /** @inheritDoc */
    public function earnedBefore(int $collaboratorId, array $exceptObligationIds, \DateTimeInterface $before): bool
    {
        foreach ($this->countingRewards($collaboratorId, $exceptObligationIds, $before) as $page) {
            if ($page !== []) {
                return true;
            }
        }

        return false;
    }

    /** @inheritDoc */
    public function salesBefore(int $collaboratorId, array $exceptObligationIds, \DateTimeInterface $before, int $stopAt): int
    {
        /** @var ConversionDatastore|null $conversions */
        $conversions = $this->store(ConversionDatastore::class);

        if ($conversions === null) {
            return 0;
        }

        $sales = [];

        foreach ($this->countingRewards($collaboratorId, $exceptObligationIds, $before) as $page) {
            if ($page === []) {
                continue;
            }

            /** @var Conversion[] $found */
            $found = $conversions->andWhere([['column' => 'obligationId', 'operator' => 'IN', 'value' => array_map(static fn(Obligation $reward): int => $reward->getId(), $page)]]);

            foreach ($found as $conversion) {
                $transactionId = $conversion->getTransactionId();

                if ($transactionId !== null) {
                    $sales[$transactionId] = true;
                }
            }

            if (count($sales) >= $stopAt) {
                return $stopAt;
            }
        }

        return count($sales);
    }

    /** @inheritDoc */
    public function earningsBefore(int $collaboratorId, string $currency, array $exceptObligationIds, \DateTimeInterface $before, int $stopAt): int
    {
        $currency = strtoupper($currency);
        $earned = 0;

        foreach ($this->countingRewards($collaboratorId, $exceptObligationIds, $before) as $page) {
            foreach ($page as $reward) {
                if (strtoupper($reward->getAwardType()) === $currency) {
                    $earned = MoneyMath::add($earned, $reward->getValue());
                }
            }

            if ($earned >= $stopAt) {
                return $stopAt;
            }
        }

        return $earned;
    }

    /** @inheritDoc */
    public function distributorIdsOfDistributions(array $distributionIds): array
    {
        if ($distributionIds === []) {
            return [];
        }

        /** @var DistributionDatastore|null $distributions */
        $distributions = $this->store(DistributionDatastore::class);

        if ($distributions === null) {
            return [];
        }

        $distributors = [];

        /** @var Distribution[] $found */
        $found = $distributions->findMultiple(array_values(array_unique($distributionIds)));

        foreach ($found as $distribution) {
            $distributors[$distribution->getId()] = $distribution->getDistributorId();
        }

        return $distributors;
    }

    /**
     * The collaborator's rewards that count, one page of the read at a time,
     * newest first. A page where none counts comes back empty and the read
     * goes on, so a page limit never turns a yes into a no. The read ends at
     * a short page, or when the caller stops asking.
     *
     * @param list<int> $exceptObligationIds
     * @return \Generator<int, list<Obligation>>
     * @throws DatastoreErrorException
     */
    private function countingRewards(int $collaboratorId, array $exceptObligationIds, \DateTimeInterface $before): \Generator
    {
        /** @var ObligationDatastore|null $obligations */
        $obligations = $this->store(ObligationDatastore::class);

        if ($obligations === null) {
            return;
        }

        $except = array_flip($exceptObligationIds);
        $cutoff = $before->format('Y-m-d H:i:s');

        // A reward stored in the same second as the happening's own comes before it when its id is lower, so back-to-back sales are told apart. With none left out, only an earlier second counts.
        $lowestExcept = $exceptObligationIds === [] ? PHP_INT_MIN : min($exceptObligationIds);

        for ($offset = null;; $offset = ($offset ?? 0) + self::PAGE) {
            /** @var Obligation[] $page */
            $page = $obligations->andWhere([
                ['column' => 'collaboratorId', 'operator' => '=', 'value' => $collaboratorId],
                ['column' => 'dateCreated', 'operator' => '<=', 'value' => $cutoff],
            ], self::PAGE, $offset, 'id', 'DESC');

            // What RewardEarned announces: not held, worth something, not deleted and not a test sale's.
            yield array_values(array_filter($page, static fn(Obligation $reward): bool => !isset($except[$reward->getId()])
                && ($reward->getCreatedDate()->format('Y-m-d H:i:s') < $cutoff || $reward->getId() < $lowestExcept)
                && $reward->getStatus() !== ObligationStatuses::Deleted
                && $reward->getValue() > 0
                && !$reward->isHeldForReview()
                && !$reward->isFromTestSale()));

            if (count($page) < self::PAGE) {
                return;
            }
        }
    }

    /**
     * A datastore by its interface's name, or null when this build doesn't
     * ship it. It is asked of the container by name on purpose, since a
     * constructor parameter would fail to build where an edition strips the
     * module.
     *
     * @param class-string $interface
     */
    private function store(string $interface): ?object
    {
        if (!array_key_exists($interface, $this->stores)) {
            $this->stores[$interface] = $this->resolve($interface);
        }

        return $this->stores[$interface];
    }

    /**
     * @param class-string $interface
     */
    private function resolve(string $interface): ?object
    {
        if (!ShippedCode::has($interface)) {
            return null;
        }

        try {
            // @phpstan-ignore phpnomad.di.serviceLocator
            return $this->container->get($interface);
        } catch (DiException) {
            return null;
        }
    }
}
