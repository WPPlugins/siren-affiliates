<?php

namespace Siren\Inbound\Service\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Conversions\Core\Datastores\Conversion\Interfaces\ConversionDatastore;
use Siren\Conversions\Core\Models\Conversion;
use Siren\Conversions\Core\Services\RewardApprovedAnnouncer;
use Siren\Engagements\Core\Datastores\Engagement\Interfaces\EngagementDatastore;
use Siren\Engagements\Core\Models\Engagement;
use Siren\Coupons\Core\Datastores\CouponUse\Interfaces\CouponUseDatastore;
use Siren\EventForwarding\Core\Services\ForwardedBinding;
use Siren\Inbound\Core\Interfaces\SupportsTestMode;
use Siren\Mappings\Core\Datastores\Mapping\Interfaces\MappingDatastore;
use Siren\Mappings\Core\Models\Mapping;
use Siren\Notes\Core\Datastores\Note\Interfaces\NoteDatastore;
use Siren\Notes\Core\Datastores\NoteSource\Interfaces\NoteSourceDatastore;
use Siren\Notes\Core\Datastores\NoteVersion\Interfaces\NoteVersionDatastore;
use Siren\Notes\Core\Models\NoteSource;
use Siren\Obligations\Core\Datastores\Obligation\Interfaces\ObligationDatastore;
use Siren\Obligations\Core\Datastores\ObligationSupersession\Interfaces\ObligationSupersessionDatastore;
use Siren\Obligations\Core\Enums\RewardNotIssuedReasons;
use Siren\Obligations\Core\Models\Obligation;
use Siren\Obligations\Core\Services\RewardNotIssuedAnnouncer;
use Siren\Obligations\Core\Models\ObligationSupersession;
use Siren\Opportunities\Core\Datastores\Opportunity\Interfaces\OpportunityDatastore;
use Siren\Transactions\Core\Datastores\Transaction\Interfaces\TransactionDatastore;
use Siren\Transactions\Core\Datastores\TransactionDetail\Interfaces\TransactionDetailDatastore;
use Siren\Transactions\Core\Datastores\TransactionDetailAttribute\Interfaces\TransactionDetailAttributeDatastore;
use Siren\Transactions\Core\Models\Transaction;
use Siren\Transactions\Core\Models\TransactionDetail;
use Siren\Transactions\Core\Services\TestSaleContext;
use Siren\Utilities\Core\Datastores\Moment\Interfaces\MomentDatastore;

/**
 * Deletes every test sale of the organization and everything it made.
 *
 * A test sale is one an admin sent ({@see TestSaleService}) or one a store's
 * test mode delivered, such as a Stripe test-mode purchase
 * ({@see \Siren\Inbound\Service\Rest\ReceiveInboundWebhook}). Either
 * writes the records a store's sale writes: the transaction and its lines,
 * the conversions and their rewards, a refund's replaced rewards, the coupon
 * uses, the notes about them, and the order's mappings. This removes all of
 * them. Nothing a test sale made was counted toward usage, balances,
 * earnings or distributions, so there is nothing to take back there.
 *
 * The opportunities and engagements a test opened are deleted too
 * ({@see \Siren\Inbound\Service\Listeners\RememberTestRecords}). A visit
 * that was there before the test, such as the merchant's own click on a
 * referral link before a Stripe test purchase, stays, and its referral stays
 * spent as a real purchase would leave it. So do the products and codes a
 * store's test mode sent: they mirror the store's test catalog, apart from
 * the live one.
 *
 * A site check visit opens a test opportunity and no sale
 * ({@see SiteCheckService}). It is deleted with the rest, even when the org
 * has sent no test sale, and so is the check's note of it.
 *
 * Only records tied to a transaction marked as a test, or kept under a test
 * type, are touched. A reward is deleted only when it is a test sale's, so a
 * real reward can never be removed here, and a test sale's reward is never in
 * a payout. The Test mode tab keeps its log, without the links
 * ({@see \Siren\Inbound\Service\Listeners\UnlinkDeletedTestSales}).
 *
 * The caller runs this in a unit of work, so a failure part way leaves every
 * test sale in place.
 */
class TestSaleEraser
{
    /** The note source types of the records a test sale makes. */
    protected const NOTE_SOURCES = ['transaction', 'conversion', 'obligation', 'engagement', 'opportunity'];

    /** The kinds of mapping a store's test mode keeps under its test integration. */
    protected const TEST_MAPPING_KINDS = ['order', 'customer', 'subscription', 'order_claim'];

    public function __construct(
        protected TransactionDatastore $transactions,
        protected TransactionDetailDatastore $details,
        protected TransactionDetailAttributeDatastore $attributes,
        protected ConversionDatastore $conversions,
        protected ObligationDatastore $obligations,
        protected EngagementDatastore $engagements,
        protected OpportunityDatastore $opportunities,
        protected MappingDatastore $mappings,
        protected NoteDatastore $notes,
        protected NoteSourceDatastore $noteSources,
        protected NoteVersionDatastore $noteVersions,
        protected MomentDatastore $moments,
        protected ?ObligationSupersessionDatastore $supersessions = null,
        protected ?CouponUseDatastore $couponUses = null,
        protected ?InboundSourceProviderService $sources = null,
        protected ?SiteCheckService $siteChecks = null
    ) {
    }

    /**
     * Deletes every test sale.
     *
     * @return int How many test sales were deleted.
     * @throws DatastoreErrorException
     */
    public function eraseAll(): int
    {
        /** @var Transaction[] $sales */
        $sales = $this->transactions->andWhere([
            ['column' => 'isTest', 'operator' => '=', 'value' => 1],
        ]);

        $opportunityIds = array_values(array_unique($this->testRecords('opportunity')));

        // A site check opens a test opportunity without a sale.
        if ($sales === [] && $opportunityIds === []) {
            return 0;
        }

        $removed = array_fill_keys(self::NOTE_SOURCES, []);
        $momentKeys = [];
        $saleIds = [];

        foreach ($sales as $sale) {
            $saleIds[] = $sale->getId();
            $this->eraseReplacedRewardsOf($sale->getId(), $removed);
            $this->eraseConversionsOf($sale->getId(), $removed, $momentKeys);

            if ($sale->getOpportunityId() !== null) {
                foreach (['engagement_used', 'engagement_ended', 'not_awarded'] as $reason) {
                    $momentKeys[] = 'sale-earned-nothing:' . $sale->getOpportunityId() . ':' . $reason;
                }
            }
            $this->eraseLinesOf($sale->getId());

            $this->deleteSaleAndItsClaim($sale->getId());
            $removed['transaction'][] = $sale->getId();
        }

        $this->eraseCouponUses($saleIds, $opportunityIds);

        foreach ($opportunityIds as $opportunityId) {
            foreach ($this->engagementsOn($opportunityId) as $engagement) {
                $this->engagements->delete($engagement->getId());
                $removed['engagement'][] = $engagement->getId();
            }

            try {
                $this->opportunities->delete($opportunityId);
                $removed['opportunity'][] = $opportunityId;
            } catch (RecordNotFoundException $e) {
                // Already gone.
            }
        }

        // The engagements a test added to a visit that was there before it.
        foreach (array_diff(array_unique($this->testRecords('engagement')), $removed['engagement']) as $engagementId) {
            try {
                $this->engagements->delete($engagementId);
                $removed['engagement'][] = $engagementId;
            } catch (RecordNotFoundException $e) {
                // Already gone.
            }
        }

        // The order claims and the opportunity links of every test sale.
        /** @phpstan-ignore argument.type (deleteWhere's vendor docblock types the conditions as array{string, string}; it takes a list of clauses, which it wraps in one AND group) */
        $this->mappings->deleteWhere([
            ['column' => 'externalType', 'operator' => '=', 'value' => TestSaleService::BINDING_TYPE],
        ]);

        $this->eraseTestModeMappings();
        $this->siteChecks?->forgetOpportunities($removed['opportunity']);
        $this->eraseNotes($removed);
        $this->eraseMoments($momentKeys);

        return count($sales);
    }

    /**
     * Deletes one test sale an API call sent, and nothing else.
     *
     * Such a sale has no opportunity and earns nothing. One that does was made
     * another way and may be in use, so it stays, and so does anything that
     * isn't a test.
     *
     * @return bool Whether the sale was deleted.
     * @throws DatastoreErrorException
     */
    public function eraseApiSale(int $transactionId): bool
    {
        try {
            /** @var Transaction $sale */
            $sale = $this->transactions->find($transactionId);
        } catch (RecordNotFoundException $e) {
            return false;
        }

        $earned = $this->conversions->countAndWhere([
            ['column' => 'transactionId', 'operator' => '=', 'value' => $transactionId],
        ]);

        if (!$sale->isTest() || $sale->getOpportunityId() !== null || $earned > 0) {
            return false;
        }

        $this->deleteSaleAndItsClaim($transactionId);
        $this->eraseNotes(['transaction' => [$transactionId]]);

        return true;
    }

    /**
     * Deletes a sale and the claim on its order id, so the same order id can
     * be sent again. The sale's lines and order link go with it
     * ({@see \Siren\Transactions\Core\Listeners\RemoveDeletedTransactionMappings}).
     *
     * @throws DatastoreErrorException
     */
    protected function deleteSaleAndItsClaim(int $transactionId): void
    {
        /** @var Mapping[] $orders */
        $orders = $this->mappings->andWhere([
            ['column' => 'localId', 'operator' => '=', 'value' => $transactionId],
            ['column' => 'localType', 'operator' => '=', 'value' => 'transaction'],
        ]);

        $this->transactions->delete($transactionId);

        foreach ($orders as $order) {
            /** @phpstan-ignore argument.type (deleteWhere's vendor docblock types the conditions as array{string, string, mixed}) */
            $this->mappings->deleteWhere([
                ['column' => 'externalType', 'operator' => '=', 'value' => $order->getExternalType()],
                ['column' => 'externalId', 'operator' => '=', 'value' => $order->getExternalId()],
            ]);
        }
    }

    /**
     * The ids of the records of one type a test opened: the visits of the
     * test sales an admin sent, and every opportunity or engagement a test
     * opened ({@see \Siren\Inbound\Service\Listeners\RememberTestRecords}).
     *
     * @return list<int>
     * @throws DatastoreErrorException
     */
    protected function testRecords(string $localType): array
    {
        /** @var Mapping[] $links */
        $links = $this->mappings->andWhere([
            ['column' => 'externalType', 'operator' => '=', 'value' => TestSaleService::BINDING_TYPE],
            ['column' => 'localType', 'operator' => '=', 'value' => $localType],
        ]);

        return array_values(array_map(fn(Mapping $link) => (int) $link->getLocalId(), $links));
    }

    /**
     * Deletes the rewards a refund replaced on the sale, and the records of
     * the replacement. The conversion names only its newest reward, which
     * {@see self::eraseConversionsOf()} deletes.
     *
     * @param array<string, list<int>> $removed The ids deleted so far, by note source type.
     * @throws DatastoreErrorException
     */
    protected function eraseReplacedRewardsOf(int $transactionId, array &$removed): void
    {
        $supersessions = $this->supersessions;

        if ($supersessions === null) {
            return;
        }

        /** @var ObligationSupersession[] $replaced */
        $replaced = $supersessions->andWhere([
            ['column' => 'transactionId', 'operator' => '=', 'value' => $transactionId],
        ]);

        foreach ($replaced as $supersession) {
            foreach ([$supersession->getSupersededObligationId(), $supersession->getSupersedingObligationId()] as $obligationId) {
                if ($obligationId !== null) {
                    $this->eraseTestReward($obligationId, $removed);
                }
            }

            $supersessions->delete($supersession->getId());
        }
    }

    /**
     * Deletes a reward when it is a test sale's.
     *
     * @param array<string, list<int>> $removed The ids deleted so far, by note source type.
     * @throws DatastoreErrorException
     */
    protected function eraseTestReward(int $obligationId, array &$removed): void
    {
        try {
            /** @var Obligation $obligation */
            $obligation = $this->obligations->find($obligationId);
        } catch (RecordNotFoundException $e) {
            return;
        }

        if ($obligation->isFromTestSale()) {
            $this->obligations->delete($obligationId);
            $removed['obligation'][] = $obligationId;
        }
    }

    /**
     * Deletes the coupon uses the test sales recorded, and those raised on a
     * visit a test opened.
     *
     * @param list<int> $saleIds
     * @param list<int> $opportunityIds
     * @throws DatastoreErrorException
     */
    protected function eraseCouponUses(array $saleIds, array $opportunityIds): void
    {
        if ($this->couponUses === null) {
            return;
        }

        foreach (['transactionId' => $saleIds, 'opportunityId' => $opportunityIds] as $column => $ids) {
            if ($ids === []) {
                continue;
            }

            /** @phpstan-ignore argument.type (deleteWhere's vendor docblock types the conditions as array{string, string}; it takes a list of clauses, which it wraps in one AND group) */
            $this->couponUses->deleteWhere([
                ['column' => $column, 'operator' => 'IN', 'value' => $ids],
            ]);
        }
    }

    /**
     * Deletes what a store's test mode remembered about its orders and
     * customers: every mapping under a test integration's types, such as
     * `stripe_test_customer@property:7`. The test orders' own mappings went
     * with their transactions.
     *
     * @throws DatastoreErrorException
     */
    protected function eraseTestModeMappings(): void
    {
        if ($this->sources === null) {
            return;
        }

        foreach ($this->sources->getSlugs() as $slug) {
            $source = $this->sources->get((string) $slug);

            if (!$source instanceof SupportsTestMode || !$source->supportsTestMode()) {
                continue;
            }

            foreach (self::TEST_MAPPING_KINDS as $kind) {
                $type = TestSaleContext::testIntegration((string) $slug) . '_' . $kind;

                foreach ([
                    ['column' => 'externalType', 'operator' => '=', 'value' => $type],
                    ['column' => 'externalType', 'operator' => 'LIKE', 'value' => addcslashes($type, '%_\\') . ForwardedBinding::PROPERTY_SEPARATOR . '%'],
                ] as $clause) {
                    /** @phpstan-ignore argument.type (deleteWhere's vendor docblock types the conditions as array{string, string}; it takes a list of clauses, which it wraps in one AND group) */
                    $this->mappings->deleteWhere([$clause]);
                }
            }
        }
    }

    /**
     * Deletes the sale's conversions and their rewards.
     *
     * @param array<string, list<int>> $removed The ids deleted so far, by note source type.
     * @param list<string> $momentKeys The announcements to forget, which the conversions add to.
     * @throws DatastoreErrorException
     */
    protected function eraseConversionsOf(int $transactionId, array &$removed, array &$momentKeys): void
    {
        /** @var Conversion[] $conversions */
        $conversions = $this->conversions->andWhere([
            ['column' => 'transactionId', 'operator' => '=', 'value' => $transactionId],
        ]);

        foreach ($conversions as $conversion) {
            $obligationId = $conversion->getObligationId();

            if ($obligationId !== null) {
                $this->eraseTestReward($obligationId, $removed);
            }

            try {
                /** @var Engagement $engagement */
                $engagement = $this->engagements->find($conversion->getEngagementId());

                // The announcements made for this sale's rewards, by the
                // keys RewardEarnedAnnouncer and RewardApprovedAnnouncer use.
                $collaboratorId = $engagement->getCollaboratorId();
                $momentKeys[] = 'reward-earned:transaction:' . $transactionId . ':' . $collaboratorId;
                $momentKeys[] = 'reward-held:transaction:' . $transactionId . ':' . $collaboratorId;
                $momentKeys[] = RewardApprovedAnnouncer::key($conversion, $collaboratorId);

                foreach (RewardNotIssuedReasons::getValues() as $reason) {
                    $momentKeys[] = RewardNotIssuedAnnouncer::key($conversion->getId(), $reason);
                }
            } catch (RecordNotFoundException $e) {
                // Nothing to follow.
            }

            $this->conversions->delete($conversion->getId());
            $removed['conversion'][] = $conversion->getId();
        }
    }

    /**
     * Deletes the sale's lines and their attributes.
     *
     * @throws DatastoreErrorException
     */
    protected function eraseLinesOf(int $transactionId): void
    {
        try {
            /** @var TransactionDetail[] $lines */
            $lines = $this->details->getDetailsForTransactionId($transactionId);
        } catch (RecordNotFoundException $e) {
            return;
        }

        foreach ($lines as $line) {
            /** @phpstan-ignore argument.type (deleteWhere's vendor docblock types the conditions as array{string, string}; it takes a list of clauses, which it wraps in one AND group) */
            $this->attributes->deleteWhere([
                ['column' => 'transactionDetailId', 'operator' => '=', 'value' => $line->getId()],
            ]);
            $this->details->delete($line->getId());
        }
    }

    /**
     * @return Engagement[]
     * @throws DatastoreErrorException
     */
    protected function engagementsOn(int $opportunityId): array
    {
        try {
            return $this->engagements->getEngagementsForOpportunity($opportunityId);
        } catch (RecordNotFoundException $e) {
            return [];
        }
    }

    /**
     * Deletes the notes about the deleted records, with every link each note
     * had, so they leave no trace on a collaborator's or program's timeline
     * either.
     *
     * @param array<string, list<int>> $removed The ids deleted, by note source type.
     * @throws DatastoreErrorException
     */
    protected function eraseNotes(array $removed): void
    {
        $noteIds = [];

        foreach ($removed as $type => $ids) {
            if ($ids === []) {
                continue;
            }

            /** @var NoteSource[] $sources */
            $sources = $this->noteSources->andWhere([
                ['column' => 'sourceType', 'operator' => '=', 'value' => $type],
                ['column' => 'sourceId', 'operator' => 'IN', 'value' => array_values(array_unique($ids))],
            ]);

            foreach ($sources as $source) {
                $noteIds[] = $source->getNoteId();
            }
        }

        $noteIds = array_values(array_unique($noteIds));

        if ($noteIds === []) {
            return;
        }

        // What these notes used to say goes first, while their links still find them.
        $this->noteVersions->eraseOfNotes($noteIds);

        /** @phpstan-ignore argument.type (deleteWhere's vendor docblock types the conditions as array{string, string}; it takes a list of clauses, which it wraps in one AND group) */
        $this->noteSources->deleteWhere([
            ['column' => 'noteId', 'operator' => 'IN', 'value' => $noteIds],
        ]);

        foreach ($noteIds as $noteId) {
            try {
                $this->notes->delete($noteId);
            } catch (RecordNotFoundException $e) {
                // Already gone.
            }
        }
    }

    /**
     * Forgets the announcements made for the deleted rewards.
     *
     * @param list<string> $keys
     * @throws DatastoreErrorException
     */
    protected function eraseMoments(array $keys): void
    {
        $keys = array_values(array_unique($keys));

        if ($keys === []) {
            return;
        }

        /** @phpstan-ignore argument.type (deleteWhere's vendor docblock types the conditions as array{string, string}; it takes a list of clauses, which it wraps in one AND group) */
        $this->moments->deleteWhere([
            ['column' => 'momentKey', 'operator' => 'IN', 'value' => $keys],
        ]);
    }
}
