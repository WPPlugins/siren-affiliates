<?php

namespace Siren\RuleTriggers\Service\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Di\Interfaces\InstanceProvider;
use Siren\Collaborators\Core\Models\CollaboratorsPrograms;
use Siren\Collaborators\Core\Interfaces\CollaboratorsProgramsDatastore;
use Siren\Conversions\Core\Models\Conversion;
use Siren\Conversions\Core\Datastores\Conversion\Interfaces\ConversionDatastore;
use Siren\Engagements\Core\Models\Engagement;
use Siren\Engagements\Core\Datastores\Engagement\Interfaces\EngagementDatastore;
use Siren\Obligations\Core\Models\Obligation;
use Siren\Obligations\Core\Enums\ObligationStatuses;
use Siren\Obligations\Core\Datastores\Obligation\Interfaces\ObligationDatastore;
use Siren\Products\Core\Datastores\Product\Interfaces\ProductDatastore;
use Siren\Products\Core\Models\Product;
use Siren\Products\Core\Models\TransactionDetailProduct;
use Siren\Products\Core\Datastores\TransactionDetailProduct\Interfaces\TransactionDetailProductDatastore;
use Siren\RuleTriggers\Core\Interfaces\RuleTriggerFacts;
use Siren\Transactions\Core\Models\Transaction;
use Siren\Transactions\Core\Models\TransactionDetail;
use Siren\Transactions\Core\Datastores\Transaction\Interfaces\TransactionDatastore;
use Siren\Transactions\Core\Datastores\TransactionDetail\Interfaces\TransactionDetailDatastore;

/**
 * Reads trigger facts through the org's own datastores. Each method runs a
 * bounded number of reads for one happening: no read loops per row beyond
 * the ids the happening names.
 *
 * `lastRewardBefore()` reads the collaborator's rewards created before the
 * cutoff, newest first, {@see LAST_REWARD_PAGE} at a time, and stops at the
 * first one that counts: not one of the happening's own, not deleted, and
 * not from a test sale (its conversion's transaction has `isTest`). A page
 * whose every reward is left out leads to the next page, so a collaborator
 * with more left-out rewards than one page still gets the right answer. The
 * cap only ever drops older rewards, which can't change it (KB 589, D6).
 * Every read is tenant scoped.
 *
 * A test sale's reward is told by its conversion's transaction, which this
 * class reads through the container on first need (`InstanceProvider`) rather
 * than as a constructor parameter: the settings that need it are rare, and the
 * services here build in a container that binds only the datastores listed
 * in the constructor (RuleTriggerServicesWithoutOptionalModulesTest).
 */
class StoredRuleTriggerFacts implements RuleTriggerFacts
{
    /** How many rewards one read of {@see lastRewardBefore()} takes. */
    public const LAST_REWARD_PAGE = 100;

    /** The most merges {@see currentProductIds()} follows from one product, so a cycle of merges can't loop. */
    private const MAX_MERGE_HOPS = 10;

    public function __construct(
        protected ConversionDatastore $conversions,
        protected EngagementDatastore $engagements,
        protected ObligationDatastore $obligations,
        protected CollaboratorsProgramsDatastore $collaboratorPrograms,
        protected TransactionDetailDatastore $transactionDetails,
        protected TransactionDetailProductDatastore $lineProducts,
        protected ProductDatastore $products,
        protected ?InstanceProvider $container = null
    ) {
    }

    /** @inheritDoc */
    public function programIdsOfConversions(array $conversionIds): array
    {
        if ($conversionIds === []) {
            return [];
        }

        $byId = [];

        /** @var Conversion[] $found */
        $found = $this->conversions->findMultiple($conversionIds);

        foreach ($found as $conversion) {
            $byId[$conversion->getId()] = $conversion->getEngagementId();
        }

        $engagementIds = [];

        foreach ($conversionIds as $id) {
            if (isset($byId[$id])) {
                $engagementIds[] = $byId[$id];
            }
        }

        return $this->programIdsOfEngagements($engagementIds);
    }

    /** @inheritDoc */
    public function programIdsOfObligations(array $obligationIds): array
    {
        if ($obligationIds === []) {
            return [];
        }

        $byObligation = [];

        /** @var Conversion[] $found */
        $found = $this->conversions->andWhere([['column' => 'obligationId', 'operator' => 'IN', 'value' => $obligationIds]]);

        foreach ($found as $conversion) {
            $byObligation[$conversion->getObligationId()][] = $conversion->getEngagementId();
        }

        $engagementIds = [];

        foreach ($obligationIds as $id) {
            array_push($engagementIds, ...($byObligation[$id] ?? []));
        }

        return $this->programIdsOfEngagements($engagementIds);
    }

    /** @inheritDoc */
    public function programIdsOfCollaborator(int $collaboratorId): array
    {
        $programIds = [];

        /** @var CollaboratorsPrograms[] $bindings */
        $bindings = $this->collaboratorPrograms->andWhere([['column' => 'collaboratorId', 'operator' => '=', 'value' => $collaboratorId]]);

        foreach ($bindings as $binding) {
            $programIds[$binding->getProgramId()] = true;
        }

        return array_keys($programIds);
    }

    /** @inheritDoc */
    public function productIdsOfTransaction(int $transactionId): array
    {
        $detailIds = [];

        /** @var TransactionDetail[] $details */
        $details = $this->transactionDetails->andWhere([['column' => 'transactionId', 'operator' => '=', 'value' => $transactionId]]);

        foreach ($details as $detail) {
            $detailIds[] = $detail->getId();
        }

        if ($detailIds === []) {
            return [];
        }

        $productIds = [];

        /** @var TransactionDetailProduct[] $lines */
        $lines = $this->lineProducts->andWhere([['column' => 'transactionDetailId', 'operator' => 'IN', 'value' => $detailIds]]);

        foreach ($lines as $line) {
            $productIds[] = $line->getProductId();
        }

        return $this->currentProductIds($productIds);
    }

    /** @inheritDoc */
    public function currentProductIds(array $productIds): array
    {
        if ($productIds === []) {
            return [];
        }

        // Each product's merge target, read in rounds of the ids not seen yet.
        $mergedInto = [];
        $unseen = array_values(array_unique($productIds));

        for ($hop = 0; $unseen !== [] && $hop <= self::MAX_MERGE_HOPS; $hop++) {
            $next = [];

            /** @var Product[] $found */
            $found = $this->products->findMultiple($unseen);

            foreach ($found as $product) {
                $target = $product->getMergedIntoId();
                $mergedInto[$product->getId()] = $target;

                if ($target !== null && !array_key_exists($target, $mergedInto)) {
                    $next[$target] = $target;
                }
            }

            foreach ($unseen as $id) {
                $mergedInto[$id] ??= null;
            }

            $unseen = array_values(array_diff($next, array_keys($mergedInto)));
        }

        $current = [];

        foreach ($productIds as $id) {
            $hops = 0;

            while (($mergedInto[$id] ?? null) !== null && $hops++ < self::MAX_MERGE_HOPS) {
                $id = $mergedInto[$id];
            }

            $current[$id] = true;
        }

        return array_keys($current);
    }

    /** @inheritDoc */
    public function lastRewardBefore(int $collaboratorId, array $exceptObligationIds, \DateTimeInterface $before): ?\DateTimeImmutable
    {
        $except = array_flip($exceptObligationIds);

        for ($offset = null;; $offset = ($offset ?? 0) + self::LAST_REWARD_PAGE) {
            /** @var Obligation[] $page */
            $page = $this->obligations->andWhere([
                ['column' => 'collaboratorId', 'operator' => '=', 'value' => $collaboratorId],
                ['column' => 'dateCreated', 'operator' => '<', 'value' => $before->format('Y-m-d H:i:s')],
            ], self::LAST_REWARD_PAGE, $offset, 'dateCreated', 'DESC');

            $candidates = [];

            foreach ($page as $obligation) {
                if (isset($except[$obligation->getId()]) || $obligation->getStatus() === ObligationStatuses::Deleted || $obligation->isFromTestSale()) {
                    continue;
                }

                $candidates[$obligation->getId()] = $obligation;
            }

            if ($candidates !== []) {
                $testSales = $this->idsFromTestSales(array_keys($candidates));

                foreach ($candidates as $id => $obligation) {
                    if (!isset($testSales[$id])) {
                        return \DateTimeImmutable::createFromMutable($obligation->getCreatedDate());
                    }
                }
            }

            if (count($page) < self::LAST_REWARD_PAGE) {
                return null;
            }
        }
    }

    /** @inheritDoc */
    public function rewardsOf(array $obligationIds): array
    {
        if ($obligationIds === []) {
            return [];
        }

        $found = [];

        /** @var Obligation[] $stored */
        $stored = $this->obligations->findMultiple($obligationIds);

        foreach ($stored as $obligation) {
            if ($obligation->getStatus() !== ObligationStatuses::Deleted) {
                $found[$obligation->getId()] = $obligation;
            }
        }

        $rewards = [];

        foreach ($obligationIds as $id) {
            if (isset($found[$id])) {
                $rewards[] = [
                    'id' => $id,
                    'amount' => $found[$id]->getValue(),
                    'currency' => strtoupper($found[$id]->getAwardType()),
                    'createdAt' => \DateTimeImmutable::createFromMutable($found[$id]->getCreatedDate()),
                ];
                unset($found[$id]);
            }
        }

        return $rewards;
    }

    /**
     * The programs of the engagements, each once, in the order first found.
     *
     * @param list<int> $engagementIds
     * @return list<int>
     * @throws DatastoreErrorException
     */
    private function programIdsOfEngagements(array $engagementIds): array
    {
        if ($engagementIds === []) {
            return [];
        }

        $byId = [];

        /** @var Engagement[] $stored */
        $stored = $this->engagements->findMultiple(array_values(array_unique($engagementIds)));

        foreach ($stored as $engagement) {
            $byId[$engagement->getId()] = $engagement->getProgramId();
        }

        $programIds = [];

        foreach ($engagementIds as $id) {
            if (isset($byId[$id])) {
                $programIds[$byId[$id]] = true;
            }
        }

        return array_keys($programIds);
    }

    /**
     * Which of the rewards came from a test sale: one of its conversions
     * belongs to a transaction an admin sent as a test. Two reads for the
     * whole list.
     *
     * @param list<int> $obligationIds
     * @return array<int, true> Keyed by reward id.
     * @throws DatastoreErrorException
     */
    private function idsFromTestSales(array $obligationIds): array
    {
        $transactionOf = [];

        /** @var Conversion[] $conversions */
        $conversions = $this->conversions->andWhere([['column' => 'obligationId', 'operator' => 'IN', 'value' => $obligationIds]]);

        foreach ($conversions as $conversion) {
            $obligationId = $conversion->getObligationId();
            $transactionId = $conversion->getTransactionId();

            if ($obligationId !== null && $transactionId !== null) {
                $transactionOf[$obligationId][] = $transactionId;
            }
        }

        if ($transactionOf === []) {
            return [];
        }

        $testTransactions = [];

        /** @var Transaction[] $transactions */
        $transactions = $this->transactions()->findMultiple(array_values(array_unique(array_merge(...array_values($transactionOf)))));

        foreach ($transactions as $transaction) {
            if ($transaction->isTest()) {
                $testTransactions[$transaction->getId()] = true;
            }
        }

        $testSales = [];

        foreach ($transactionOf as $obligationId => $transactionIds) {
            foreach ($transactionIds as $transactionId) {
                if (isset($testTransactions[$transactionId])) {
                    $testSales[$obligationId] = true;
                }
            }
        }

        return $testSales;
    }

    private function transactions(): TransactionDatastore
    {
        if ($this->container === null) {
            throw new \LogicException('Reading whether a reward came from a test sale needs the container.');
        }

        // The container is asked by name on purpose, as StoredRuleTriggerRecords does:
        // see the class docblock for why this isn't a constructor parameter.
        // @phpstan-ignore phpnomad.di.serviceLocator
        return $this->container->get(TransactionDatastore::class);
    }
}
