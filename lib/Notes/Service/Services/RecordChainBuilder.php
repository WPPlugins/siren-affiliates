<?php

namespace Siren\Notes\Service\Services;

use DateTime;
use Siren\Vendor\PHPNomad\Database\Services\DateFormatterService;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\HasSingleIntIdentity;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Collaborators\Core\Services\CollaboratorLabelService;
use Siren\Conversions\Core\Datastores\Conversion\Interfaces\ConversionDatastore;
use Siren\Conversions\Core\Interfaces\SaleIngestion;
use Siren\Conversions\Core\Models\Conversion;
use Siren\Coupons\Core\Datastores\Coupon\Interfaces\CouponDatastore;
use Siren\Coupons\Core\Datastores\CouponUse\Interfaces\CouponUseDatastore;
use Siren\Coupons\Core\Models\Coupon;
use Siren\Coupons\Core\Models\CouponUse;
use Siren\Engagements\Core\Datastores\Engagement\Interfaces\EngagementDatastore;
use Siren\Engagements\Core\Models\Engagement;
use Siren\Fulfillments\Core\Datastores\Payout\Interfaces\PayoutDatastore;
use Siren\Fulfillments\Core\Models\Payout;
use Siren\Notes\Core\Events\RecordChainCollaboratorsRead;
use Siren\Notes\Core\Interfaces\MemberEmailLookup;
use Siren\Obligations\Core\Datastores\Obligation\Interfaces\ObligationDatastore;
use Siren\Obligations\Core\Datastores\ObligationSupersession\Interfaces\ObligationSupersessionDatastore;
use Siren\Obligations\Core\Models\Obligation;
use Siren\Obligations\Core\Models\ObligationSupersession;
use Siren\Opportunities\Core\Datastores\Opportunity\Interfaces\OpportunityDatastore;
use Siren\Opportunities\Core\Models\Opportunity;
use Siren\Programs\Core\Datastores\Program\Interfaces\ProgramDatastore;
use Siren\Programs\Core\Models\Program;
use Siren\Notes\Core\Support\HandwrittenNote;
use Siren\Notes\Core\Support\NoteDetails;
use Siren\Notes\Service\Support\ActingMember;
use Siren\Notes\Service\Support\ReasonNotes;
use Siren\Programs\Core\Services\ProgramLabelService;
use Siren\Transactions\Core\Datastores\Transaction\Interfaces\TransactionDatastore;
use Siren\Transactions\Core\Datastores\TransactionDetail\Interfaces\TransactionDetailDatastore;
use Siren\Transactions\Core\Datastores\TransactionDetailAttribute\Interfaces\TransactionDetailAttributeDatastore;
use Siren\Transactions\Core\Enums\RefundLines;
use Siren\Transactions\Core\Models\Transaction;
use Siren\Transactions\Core\Models\TransactionDetail;
use Siren\Transactions\Core\Models\TransactionDetailAttribute;

/**
 * Builds the chain behind a record: the opportunity, the engagements that
 * competed for it, and what each one led to.
 *
 * The engine runs opportunity, engagement, transaction, conversion,
 * obligation. Several engagements, from different collaborators and
 * programs, can compete for one sale. Given any engagement, conversion,
 * obligation or transaction, this finds its opportunity or opportunities and
 * returns the whole picture, so a screen can show why a sale did or did not
 * pay.
 *
 * What it reads
 *  - Every read goes through the tenant-scoped datastores, so it sees the
 *    current org only. A record from another org is not found.
 *  - It returns ids and the display data the screens already show. Names are
 *    read from the collaborator and program datastores when asked, through
 *    the same label services the screens use. Nothing is copied into new
 *    storage.
 *  - Reads are batched by record type. The number of queries depends on the
 *    number of opportunities, never on the number of engagements.
 *
 * What it caps
 *  - An opportunity shows at most {@see ENGAGEMENT_CAP} engagements. A capped
 *    chain always keeps the engagements of the record being viewed and of
 *    every sale on the opportunity, then fills with the newest. The chain says
 *    it was capped, and how many engagements there are.
 *  - At most {@see TRANSACTION_CAP} transactions and {@see CONVERSION_CAP}
 *    conversions are read for the chain.
 *  - At most {@see OPPORTUNITY_CAP} opportunities are returned for one record.
 *
 * Which path won
 *  - An engagement's path won when it won a reward: one of its conversions has
 *    an obligation, or won a reward that came to nothing. Every such path is
 *    marked, since programs outside a group can each pay their own engagement.
 *  - A path that has not won and whose engagement is still active is open,
 *    because the sale may not have happened yet.
 *  - Every other path lost. It carries the newest near-miss note linked to
 *    its engagement or its conversions, as the reason.
 *  - A chain where nothing won and nothing is open paid nothing. It names no
 *    winner.
 *
 * How a win ended
 *  - A path whose win no longer stands is in the `reversed` state, which is
 *    only the name of the state. Its `ending` says what happened, and the
 *    chart words it from that:
 *    - `rejected`: turned down, with nothing on record that it was approved.
 *    - `reversed`: approved first, then rejected.
 *    - `order_ended`: cancelled before approval, because the order ended.
 *    - `reversed_by_order`: approved first, then reversed because the order
 *      ended.
 *    - `partly_refunded`: the reward was cancelled because a refund of part
 *      of the order brought it to nothing.
 *    - `deleted`: the reward was deleted or moved to the trash.
 *  - Approval is known from the notes: an approval note on the conversion, a
 *    status note that shows its obligation was approved, or a refund note
 *    that kept the approved status. A win is never called reversed without
 *    one of them.
 *
 * What else a chain carries
 *  - A sale's name, amount and refunds, read from its lines in one batch. Each
 *    refund is one card, grouped by the refund's own id and kind. A sale's
 *    and a conversion's `orderEnd` are the kind of the sale's newest refund.
 *  - A renewal says which sale it renews. Nothing stores that link, so this is
 *    inferred. A renewal's conversion sits on the original sale's engagement,
 *    so it belongs to the sale on that engagement, and an engagement with more
 *    than one sale names none. A sale screen shows that whole family, while
 *    the path's state and ending stay those of the sale on the screen.
 *  - The payout each reward went into.
 *  - Who decided each conversion, from its newest approval or rejection note.
 *  - A coupon code where one brought the sale to the engagement's collaborator,
 *    and the distributor a collaborator belongs to, when they belong to one.
 *
 * A sale with nothing to draw
 *  - A transaction with no path has `emptySale` set, so its screen can still
 *    draw the sale and say why nothing came of it. A sale nothing matched
 *    writes no note on purpose, so this is worked out when it's read, from what
 *    the records say now, and nothing is stored. It never claims more than that:
 *    - `no_engagement`: its opportunity has no engagement at all.
 *    - `no_engagement_before_sale`: every engagement came after the sale.
 *    - `no_opportunity`: no opportunity is on record. Ingestion drops an id
 *      that names no opportunity, and an old transaction never kept one, so
 *      those three look the same here and only this much can be said of them.
 *    - `unknown_tracking_id`: the sale names an opportunity Siren doesn't have.
 *    - `engagements_unreadable`: it has conversions, but not their engagements.
 *    - `unknown`: the cap left out engagements, so nothing can be said of them.
 *  - Whether a program took sales on the day isn't recorded, so `no_program` is
 *    never answered. Used, ended and lost engagements have paths, and aren't here.
 *  - A caller who may not read a type the answer rests on gets null.
 *
 * Why an engagement earned nothing on a later sale
 *  - The engine writes one near-miss note per opportunity and reason, so a
 *    visitor's first repeat sale has a note and the next ones have none. Each
 *    such sale is worth explaining, so this is worked out when it's read, from
 *    what the records say now, and nothing is stored or written.
 *  - A path with no conversion on the sale it's drawn for carries `notCredited`.
 *    A sale no conversion came from carries one too on a chart about no sale in
 *    particular, along with the engagements it rests on.
 *    - `engagement_used`: a conversion on an earlier sale has a reward that stands.
 *    - `engagement_used_reward_ended`: it had one, and it no longer stands.
 *    - `engagement_used_no_reward`: it never came to a reward.
 *    - `engagement_used_later`: its only conversions are on later sales.
 *    - `engagement_ended`: the engagement is no longer active.
 *    - `not_awarded`: the engagement is active, and has no conversion on this sale.
 *  - A complete engagement with no conversion on any sale, such as one a lead
 *    completed, answers nothing, and neither does a sale on another opportunity.
 *  - A near-miss note the records have overtaken gives way to this: one that a
 *    referral earned its reward when that reward no longer stands, or one that
 *    an engagement is active when it isn't any more. The activity keeps the note.
 *
 * @see NearMissReasons
 */
class RecordChainBuilder
{
    public const ENGAGEMENT_CAP = 25;
    public const TRANSACTION_CAP = 25;
    public const CONVERSION_CAP = 200;
    public const OPPORTUNITY_CAP = 5;

    /** The most times a reward is followed to the one that replaced it. */
    public const REPLACEMENT_HOPS = 5;

    /** The most near-miss notes about an opportunity shown apart from any path. */
    public const OTHER_REASON_LIMIT = 3;

    public const TYPE_ENGAGEMENT = 'engagement';
    public const TYPE_CONVERSION = 'conversion';
    public const TYPE_OBLIGATION = 'obligation';
    public const TYPE_TRANSACTION = 'transaction';

    /** @var list<string> */
    public const TYPES = [self::TYPE_ENGAGEMENT, self::TYPE_CONVERSION, self::TYPE_OBLIGATION, self::TYPE_TRANSACTION];

    /** The conversion type a renewal order earns. */
    public const CONVERSION_RENEWAL = 'renewal';

    /** The most lines read for the sales of one chart. */
    public const DETAIL_CAP = 1000;

    /** The record types a caller may be allowed to read, which the chain draws on. */
    public const READABLE_TYPES = ['engagement', 'conversion', 'obligation', 'transaction', 'payout', 'opportunity'];

    /** The blueprint keys of the notes that say why a win no longer stands. */
    public const REJECTED_KEY = 'conversion_rejected';
    public const REVERSAL_KEYS = ['conversion_cancelled_by_refund', 'conversion_rejected'];

    /** The note that a sale came after the engagement had ended. */
    public const ENDED_ENGAGEMENT_KEY = 'sale_earned_nothing_engagement_ended';

    /** The note that a payout failed, with the reason in full. */
    public const PAYOUT_FAILED_KEY = 'payout_failed';

    /** The note that says a refund came after the reward was in a sent payout, so the reward stayed. */
    public const AFTER_PAYOUT_KEY = 'refund_after_payout';

    /** The blueprint keys of the notes that can show a win was approved before it ended. */
    public const APPROVAL_KEYS = ['conversion_approved', 'obligation_status_changed'];

    /** The note on an obligation that a refund of part of the order brought to nothing. */
    public const PARTIAL_REFUND_KEY = 'obligation_superseded_after_refund_without_replacement';

    /** The statuses that mean a reward or a conversion had been approved. */
    public const APPROVED_STATUSES = ['approved', 'complete'];

    /** Turned down, with nothing on record that it was approved first. */
    public const ENDING_REJECTED = 'rejected';
    /** Approved first, then rejected. */
    public const ENDING_REVERSED = 'reversed';
    /** Cancelled before approval, because the order ended. */
    public const ENDING_ORDER_ENDED = 'order_ended';
    /** Approved first, then reversed because the order ended. */
    public const ENDING_REVERSED_BY_ORDER = 'reversed_by_order';
    /** The reward was cancelled because a refund of part of the order brought it to nothing. */
    public const ENDING_PARTLY_REFUNDED = 'partly_refunded';
    /** The reward was deleted or moved to the trash. */
    public const ENDING_DELETED = 'deleted';
    /** The paths of one chain ended in different ways. */
    public const ENDING_MIXED = 'mixed';

    /** An obligation in one of these statuses no longer stands. */
    public const REVERSED_OBLIGATION_STATUSES = ['rejected', 'cancelled', 'deleted'];

    /** A path won, and none was undone. */
    public const OUTCOME_WON = 'won';
    /** Every win ended: rejected, reversed, cancelled with its order, or deleted. The chain's `ending` says which. */
    public const OUTCOME_REVERSED = 'reversed';
    /** Nothing won yet, and an engagement is still waiting. */
    public const OUTCOME_OPEN = 'open';
    /** No engagement won the sale. */
    public const OUTCOME_NONE = 'none';

    public const PATH_WON = 'won';
    public const PATH_REVERSED = 'reversed';
    public const PATH_OPEN = 'open';
    public const PATH_LOST = 'lost';

    /** Every engagement on the sale's opportunity came after the sale. */
    public const EMPTY_NO_ENGAGEMENT_BEFORE_SALE = 'no_engagement_before_sale';
    /** The sale has conversions, and the engagements behind them can't be read. */
    public const EMPTY_ENGAGEMENTS_UNREADABLE = 'engagements_unreadable';
    /** The cap left out engagements, so nothing can be said of them. */
    public const EMPTY_UNKNOWN = 'unknown';

    /** An earlier sale's conversion has a reward that no longer stands. */
    public const NOT_CREDITED_REWARD_ENDED = 'engagement_used_reward_ended';
    /** An earlier sale's conversion came to no reward. */
    public const NOT_CREDITED_NO_REWARD = 'engagement_used_no_reward';
    /** The engagement's only conversions are on later sales. */
    public const NOT_CREDITED_USED_LATER = 'engagement_used_later';

    /**
     * The near-miss notes the records can overtake, with what no longer fits
     * them. A note that an engagement had ended stays true whatever came after.
     */
    protected const OVERTAKEN_BY = [
        'sale_earned_nothing_engagement_used' => [self::NOT_CREDITED_REWARD_ENDED, self::NOT_CREDITED_NO_REWARD],
        'sale_earned_nothing_not_awarded' => [SaleIngestion::REASON_ENGAGEMENT_USED, self::NOT_CREDITED_REWARD_ENDED, self::NOT_CREDITED_NO_REWARD, self::NOT_CREDITED_USED_LATER, SaleIngestion::REASON_ENGAGEMENT_ENDED],
    ];

    public function __construct(
        protected OpportunityDatastore $opportunities,
        protected EngagementDatastore $engagements,
        protected TransactionDatastore $transactions,
        protected ConversionDatastore $conversions,
        protected ObligationDatastore $obligations,
        protected ObligationSupersessionDatastore $supersessions,
        protected CollaboratorDatastore $collaborators,
        protected ProgramDatastore $programs,
        protected CollaboratorLabelService $collaboratorLabels,
        protected ProgramLabelService $programLabels,
        protected NearMissReasons $reasons,
        protected DateFormatterService $dates,
        protected PayoutDatastore $payouts,
        protected TransactionDetailDatastore $details,
        protected TransactionDetailAttributeDatastore $detailAttributes,
        protected CouponUseDatastore $couponUses,
        protected CouponDatastore $coupons,
        protected MemberEmailLookup $members,
        protected EventStrategy $events
    ) {
    }

    /**
     * @param string $type One of {@see TYPES}.
     * @param list<string>|null $readable The record types the caller may read, from {@see READABLE_TYPES}. Null means all of them.
     * @return array<string, mixed>
     * @throws RecordNotFoundException When the record is not in the current org.
     */
    public function build(string $type, int $id, ?array $readable = null): array
    {
        $readable ??= self::READABLE_TYPES;
        $focus = ['engagement' => [], 'conversion' => [], 'obligation' => [], 'transaction' => [], 'replacedBy' => []];
        $opportunityIds = $this->locate($type, $id, $focus);

        // The sale the screen is about, when it is about one.
        $scope = match ($type) {
            self::TYPE_TRANSACTION => $id,
            self::TYPE_CONVERSION, self::TYPE_OBLIGATION => $focus['transaction'][0] ?? null,
            default => null,
        };

        $capped = count($opportunityIds) > self::OPPORTUNITY_CAP;
        $opportunityIds = array_slice($opportunityIds, 0, self::OPPORTUNITY_CAP);

        $result = [
            'record' => ['type' => $type, 'id' => $id],
            'scopeTransactionId' => $scope,
            'replacedObligation' => isset($focus['replacedBy'][0]) ? ['id' => $id, 'replacedBy' => $focus['replacedBy'][0]] : null,
            'capped' => $capped,
            'caps' => [
                'engagements' => self::ENGAGEMENT_CAP,
                'transactions' => self::TRANSACTION_CAP,
                'conversions' => self::CONVERSION_CAP,
                'opportunities' => self::OPPORTUNITY_CAP,
            ],
            'chains' => [],
            'emptySale' => null,
        ];

        // A chain cannot be drawn without these. A caller who may not read one gets none.
        foreach (['engagement', 'conversion', 'opportunity'] as $needed) {
            if (!in_array($needed, $readable, true)) {
                return $result;
            }
        }

        if ($opportunityIds === []) {
            $result['emptySale'] = $type === self::TYPE_TRANSACTION ? $this->emptySale($id, $focus['conversion'], [], $readable) : null;

            return $result;
        }

        $opportunities = $this->indexed(Opportunity::class, $this->opportunities->findMultiple($opportunityIds));

        // Transactions on these opportunities, newest first, and those the viewed record names.
        $transactions = $this->transactionsOf($opportunityIds, $focus['transaction']);

        // Totals tell whether an opportunity's engagements need a cap.
        $totals = [];
        foreach ($opportunityIds as $opportunityId) {
            $totals[$opportunityId] = $this->engagements->countAndWhere([
                ['column' => 'opportunityId', 'operator' => '=', 'value' => $opportunityId],
            ]);
        }

        // A capped opportunity keeps its sales, which are found from the
        // conversions on its transactions. The sale on the screen comes first.
        $saleEngagementIds = [];
        $conversions = [];
        $saleTransactions = $scope !== null ? [$scope] : array_keys($transactions);
        if (max($totals) > self::ENGAGEMENT_CAP && $saleTransactions !== []) {
            $conversions = $this->indexed(Conversion::class, $this->conversions->andWhere([
                ['column' => 'transactionId', 'operator' => 'IN', 'value' => $saleTransactions],
            ], self::CONVERSION_CAP, null, 'id', 'DESC'));

            foreach ($conversions as $conversion) {
                $saleEngagementIds[] = $conversion->getEngagementId();
            }
        }

        [$shown, $leftOut] = $this->engagementsOf($opportunityIds, $totals, $focus['engagement'], $saleEngagementIds);
        $engagementIds = array_keys($shown);

        foreach ($this->indexed(Conversion::class, $engagementIds === [] ? [] : $this->conversions->andWhere([
            ['column' => 'engagementId', 'operator' => 'IN', 'value' => $engagementIds],
        ], self::CONVERSION_CAP, null, 'id', 'DESC')) as $conversionId => $conversion) {
            $conversions[$conversionId] = $conversion;
        }

        // The viewed conversion stays in view even when the cap left it out.
        $missing = array_values(array_diff($focus['conversion'], array_keys($conversions)));
        foreach ($this->indexed(Conversion::class, $missing === [] ? [] : $this->conversions->findMultiple($missing)) as $conversionId => $conversion) {
            $conversions[$conversionId] = $conversion;
        }

        // Each conversion's sale is part of the picture, even one recorded on no opportunity.
        $missing = [];
        foreach ($conversions as $conversion) {
            $transactionId = $conversion->getTransactionId();
            if ($transactionId !== null && !isset($transactions[$transactionId])) {
                $missing[] = $transactionId;
            }
        }
        foreach ($this->indexed(Transaction::class, $missing === [] ? [] : $this->transactions->findMultiple(array_values(array_unique($missing)))) as $transactionId => $transaction) {
            $transactions[$transactionId] = $transaction;
        }

        $obligationIds = array_values(array_unique(array_filter(
            array_merge(
                array_map(fn(Conversion $conversion): ?int => $conversion->getObligationId(), array_values($conversions)),
                array_map('intval', $focus['obligation'])
            )
        )));
        $obligations = $this->indexed(Obligation::class, $obligationIds === [] ? [] : $this->obligations->findMultiple($obligationIds));

        $collaborators = $this->collaboratorsOf($shown);
        $programs = $this->programsOf($shown);

        $nearMisses = $this->reasons->find([
            'engagement' => array_keys($shown),
            'conversion' => array_keys($conversions),
            'opportunity' => $opportunityIds,
        ]);

        // One read finds why each win ended, whether it was approved first, who
        // decided each conversion, and whether a refund came after a sent payout.
        $reversedObligationIds = [];
        $afterPayoutTransactionIds = [];
        foreach ($conversions as $conversion) {
            if ($this->reversed($conversion, $obligations) && $conversion->getObligationId() !== null) {
                $reversedObligationIds[] = $conversion->getObligationId();
            } elseif ($this->afterPayout($conversion, $obligations) && $conversion->getTransactionId() !== null) {
                $afterPayoutTransactionIds[] = $conversion->getTransactionId();
            }
        }
        $reversals = $this->reasons->find(
            ['conversion' => array_keys($conversions), 'obligation' => $reversedObligationIds, 'transaction' => $afterPayoutTransactionIds],
            [...self::REVERSAL_KEYS, ...self::APPROVAL_KEYS, self::PARTIAL_REFUND_KEY, self::AFTER_PAYOUT_KEY]
        );

        $extras = [
            'payouts' => in_array('payout', $readable, true) ? $this->payoutsOf($obligations) : [],
            'sales' => in_array('transaction', $readable, true) ? $this->salesOf(array_keys($transactions)) : [],
            'codes' => $this->codesOf($opportunityIds),
            'deciders' => $this->decidersOf($conversions, $reversals),
            'manualReasons' => $this->manualReasonsOf($conversions, $reversals),
            'via' => $this->distributorsOf($shown),
        ];

        $failed = array_keys(array_filter($extras['payouts'], fn(Payout $payout): bool => $payout->getStatus() === 'failed'));
        $failures = $failed === [] ? new ReasonNotes() : $this->reasons->find(['payout' => $failed], [self::PAYOUT_FAILED_KEY]);
        $extras['failures'] = $this->reasons->describe($failures, array_values(array_filter(array_map(fn(int $payoutId): ?int => $failures->linkedTo('payout', $payoutId)[0] ?? null, $failed))));
        $extras['failureNotes'] = array_filter(array_combine($failed, array_map(fn(int $payoutId): ?int => $failures->linkedTo('payout', $payoutId)[0] ?? null, $failed)));

        foreach ($opportunityIds as $opportunityId) {
            if (!isset($opportunities[$opportunityId])) {
                continue;
            }

            $result['chains'][] = $this->chain(
                $opportunities[$opportunityId],
                $totals[$opportunityId],
                $leftOut[$opportunityId] ?? 0,
                $shown,
                $transactions,
                $conversions,
                $obligations,
                $collaborators,
                $programs,
                $nearMisses,
                $reversals,
                $scope,
                $readable,
                $extras
            );
        }

        $result['emptySale'] = $type === self::TYPE_TRANSACTION ? $this->emptySale($id, $focus['conversion'], $result['chains'], $readable) : null;

        return $result;
    }

    /**
     * The sale on the screen and why nothing came of it, when no chain draws a
     * path for it. Reads only what the screen would show anyway.
     *
     * @param list<int> $conversionIds The sale's conversions.
     * @param list<array<string, mixed>> $chains
     * @param list<string> $readable
     * @return array{reason: string, transaction: array<string, mixed>, opportunity: array<string, mixed>|null}|null
     * @throws RecordNotFoundException
     */
    protected function emptySale(int $transactionId, array $conversionIds, array $chains, array $readable): ?array
    {
        foreach (['engagement', 'conversion', 'opportunity', 'transaction'] as $needed) {
            if (!in_array($needed, $readable, true)) {
                return null;
            }
        }

        foreach ($chains as $chain) {
            if ($chain['paths'] !== []) {
                return null;
            }
        }

        $transaction = $this->found(Transaction::class, $this->transactions->find($transactionId));
        $ownChain = null;

        foreach ($chains as $chain) {
            if ($chain['opportunity']['id'] === $transaction->getOpportunityId()) {
                $ownChain = $chain;
            }
        }

        $reason = match (true) {
            $conversionIds !== [] => self::EMPTY_ENGAGEMENTS_UNREADABLE,
            $transaction->getOpportunityId() === null => SaleIngestion::REASON_NO_OPPORTUNITY,
            $ownChain === null => SaleIngestion::REASON_UNKNOWN_TRACKING_ID,
            $ownChain['capped'] => self::EMPTY_UNKNOWN,
            $ownChain['engagementTotal'] > 0 => self::EMPTY_NO_ENGAGEMENT_BEFORE_SALE,
            default => SaleIngestion::REASON_NO_ENGAGEMENT,
        };

        return [
            'reason' => $reason,
            'transaction' => $this->saleRow($transaction, $this->salesOf([$transactionId]), null),
            'opportunity' => $ownChain['opportunity'] ?? null,
        ];
    }

    /**
     * A sale as a chart draws it.
     *
     * @param array<int, array<string, mixed>> $sales What {@see salesOf()} read.
     * @return array<string, mixed>
     */
    protected function saleRow(Transaction $transaction, array $sales, ?int $renewalOf): array
    {
        $sale = $sales[$transaction->getId()] ?? [];

        return [
            'id' => $transaction->getId(),
            'status' => $transaction->getStatus(),
            'isTest' => $transaction->isTest(),
            'dateCreated' => $this->date($transaction->getCreatedDate()),
            'opportunityId' => $transaction->getOpportunityId(),
            'renewalOf' => $renewalOf,
            'name' => $sale['name'] ?? null,
            'moreLines' => $sale['moreLines'] ?? 0,
            'amount' => $sale['amount'] ?? null,
            'currency' => $sale['currency'] ?? null,
            'refunded' => $sale['refunded'] ?? null,
            'orderEnd' => $sale['orderEnd'] ?? null,
            'refunds' => $sale['refunds'] ?? [],
        ];
    }

    /**
     * Whether a conversion won a reward that still stands: it won, it was not
     * rejected, and its obligation, when it has one, was not rejected,
     * cancelled or deleted.
     *
     * @param array<int, Obligation> $obligations
     */
    protected function standing(Conversion $conversion, array $obligations): bool
    {
        return $conversion->hasWon() && !$this->reversed($conversion, $obligations);
    }

    /**
     * Whether the reward is in a payout that was sent. A refund leaves such a
     * reward as it is, even when it rejects the conversion, so the win stands.
     *
     * @param array<int, Obligation> $obligations
     */
    protected function afterPayout(Conversion $conversion, array $obligations): bool
    {
        $obligationId = $conversion->getObligationId();

        return $conversion->hasWon()
            && $obligationId !== null
            && isset($obligations[$obligationId])
            && $obligations[$obligationId]->getStatus() === 'complete';
    }

    /**
     * Whether a conversion won a reward that no longer stands: a refund or a
     * rejection ended it, or its obligation was rejected, cancelled or
     * deleted. {@see ending()} says which.
     *
     * @param array<int, Obligation> $obligations
     */
    protected function reversed(Conversion $conversion, array $obligations): bool
    {
        if (!$conversion->hasWon() || $this->afterPayout($conversion, $obligations)) {
            return false;
        }

        if ($conversion->getStatus() === 'rejected') {
            return true;
        }

        $obligationId = $conversion->getObligationId();

        if ($obligationId === null) {
            return false;
        }

        return !isset($obligations[$obligationId]) || in_array($obligations[$obligationId]->getStatus(), self::REVERSED_OBLIGATION_STATUSES, true);
    }

    /**
     * How a win that no longer stands ended, as one of the `ENDING_` values,
     * or null for a conversion whose win stands or that never won.
     *
     * A win is called reversed only when the notes show it was approved
     * before the note that ended it. Without that, it was rejected. An
     * approval that came after, such as approving a conversion whose reward
     * was rejected already, does not count. A refund note on the conversion
     * says the order ended it, unless the conversion was rejected already.
     *
     * @param array<int, Obligation> $obligations
     */
    protected function ending(Conversion $conversion, array $obligations, ReasonNotes $notes): ?string
    {
        if (!$this->reversed($conversion, $obligations)) {
            return null;
        }

        $obligationId = $conversion->getObligationId();
        $obligation = $obligationId === null ? null : ($obligations[$obligationId] ?? null);

        // The conversion stands and its reward was deleted, or moved to the
        // trash, which a first delete does and which saves it as `cancelled`.
        if ($conversion->getStatus() !== 'rejected' && $obligationId !== null && ($obligation === null || in_array($obligation->getStatus(), ['deleted', 'cancelled'], true))) {
            return self::ENDING_DELETED;
        }

        // The ids of the notes that show an approval had happened by then:
        // an approval note, or a note that kept approved as the status before.
        $approvals = [];
        // An approved reward that was rejected, cancelled or deleted. Its own
        // note shows it was approved before it ended.
        $rewardTakenBack = false;
        // The newest note that ended the win, by note id, and its key.
        $endedBy = null;
        $endedKey = null;

        foreach ($notes->linkedTo('conversion', $conversion->getId()) as $noteId) {
            $key = $notes->key($noteId);
            $before = $this->detailsOf($notes, $noteId)['previousStatus'] ?? null;

            if ($key === 'conversion_approved' || ($key === 'conversion_cancelled_by_refund' && in_array($before, self::APPROVED_STATUSES, true))) {
                $approvals[] = $noteId;
            }

            // A refund that came after the conversion was rejected changed nothing.
            if (in_array($key, self::REVERSAL_KEYS, true) && !($key === 'conversion_cancelled_by_refund' && $before === 'rejected') && $noteId > (int) $endedBy) {
                $endedBy = $noteId;
                $endedKey = $key;
            }
        }

        foreach ($obligationId === null ? [] : $notes->linkedTo('obligation', $obligationId) as $noteId) {
            $key = $notes->key($noteId);

            if ($key === 'obligation_status_changed') {
                $details = $this->detailsOf($notes, $noteId);
                $wasApproved = in_array($details['previousStatus'] ?? null, self::APPROVED_STATUSES, true);

                if ($wasApproved && in_array($details['newStatus'] ?? null, self::REVERSED_OBLIGATION_STATUSES, true)) {
                    $rewardTakenBack = true;
                } elseif ($wasApproved || in_array($details['newStatus'] ?? null, self::APPROVED_STATUSES, true)) {
                    $approvals[] = $noteId;
                }
            } elseif ($key === self::PARTIAL_REFUND_KEY && $noteId > (int) $endedBy) {
                $endedBy = $noteId;
                $endedKey = $key;
            }
        }

        $approved = $rewardTakenBack;

        foreach ($approvals as $noteId) {
            $approved = $approved || $endedBy === null || $noteId <= $endedBy;
        }

        return match (true) {
            $endedKey === self::PARTIAL_REFUND_KEY => self::ENDING_PARTLY_REFUNDED,
            $endedKey === 'conversion_cancelled_by_refund' => $approved ? self::ENDING_REVERSED_BY_ORDER : self::ENDING_ORDER_ENDED,
            default => $approved ? self::ENDING_REVERSED : self::ENDING_REJECTED,
        };
    }

    /**
     * How a path's win ended: that of the conversion on the sale the screen
     * shows, or else of its newest conversion that no longer stands.
     *
     * @param list<Conversion> $conversions The path's conversions, oldest first.
     * @param array<int, string|null> $endings By conversion id.
     */
    protected function pathEnding(array $conversions, array $endings, ?int $scope): ?string
    {
        $ending = null;

        foreach ($conversions as $conversion) {
            $own = $endings[$conversion->getId()] ?? null;

            if ($own === null) {
                continue;
            }

            if ($scope !== null && $conversion->getTransactionId() === $scope) {
                return $own;
            }

            $ending = $own;
        }

        return $ending;
    }

    /**
     * @return array<string, string>
     */
    protected function detailsOf(ReasonNotes $notes, int $noteId): array
    {
        $note = $notes->note($noteId);

        return $note === null ? [] : NoteDetails::detailsOf($note->getContent());
    }

    /**
     * Finds the opportunities behind a record, and the records it names in the chain.
     *
     * @param array<string, list<int>> $focus Filled with the viewed record's ids, by type.
     * @return list<int> The opportunity ids, oldest first.
     * @throws RecordNotFoundException
     */
    protected function locate(string $type, int $id, array &$focus): array
    {
        $engagementIds = [];
        $opportunityIds = [];

        switch ($type) {
            case self::TYPE_ENGAGEMENT:
                $engagement = $this->found(Engagement::class, $this->engagements->find($id));
                $focus['engagement'] = [$id];
                $opportunityIds[] = $engagement->getOpportunityId();
                break;

            case self::TYPE_CONVERSION:
                $conversion = $this->found(Conversion::class, $this->conversions->find($id));
                $focus['conversion'] = [$id];
                $engagementIds[] = $conversion->getEngagementId();
                if ($conversion->getTransactionId() !== null) {
                    $focus['transaction'] = [$conversion->getTransactionId()];
                }
                if ($conversion->getObligationId() !== null) {
                    $focus['obligation'] = [$conversion->getObligationId()];
                }
                break;

            case self::TYPE_OBLIGATION:
                $this->found(Obligation::class, $this->obligations->find($id));
                // After a partial refund the conversion points at the obligation that replaced this one.
                $chain = $this->replacements($id);
                $focus['obligation'] = $chain;
                if (count($chain) > 1) {
                    $focus['replacedBy'] = [$chain[array_key_last($chain)]];
                }
                foreach ($this->indexed(Conversion::class, $this->conversions->andWhere([['column' => 'obligationId', 'operator' => 'IN', 'value' => $chain]], self::OPPORTUNITY_CAP + 1)) as $conversion) {
                    $focus['conversion'][] = $conversion->getId();
                    $engagementIds[] = $conversion->getEngagementId();
                    if ($conversion->getTransactionId() !== null) {
                        $focus['transaction'][] = $conversion->getTransactionId();
                    }
                }
                break;

            case self::TYPE_TRANSACTION:
                $transaction = $this->found(Transaction::class, $this->transactions->find($id));
                $focus['transaction'] = [$id];
                if ($transaction->getOpportunityId() !== null) {
                    $opportunityIds[] = $transaction->getOpportunityId();
                }
                foreach ($this->indexed(Conversion::class, $this->conversions->andWhere([['column' => 'transactionId', 'operator' => '=', 'value' => $id]], self::CONVERSION_CAP)) as $conversion) {
                    $engagementIds[] = $conversion->getEngagementId();
                    $focus['conversion'][] = $conversion->getId();
                    if ($conversion->getObligationId() !== null) {
                        $focus['obligation'][] = $conversion->getObligationId();
                    }
                }
                break;

            default:
                throw new RecordNotFoundException('Unknown record type.');
        }

        if ($engagementIds !== []) {
            foreach ($this->indexed(Engagement::class, $this->engagements->findMultiple(array_values(array_unique($engagementIds)))) as $engagement) {
                $opportunityIds[] = $engagement->getOpportunityId();
                if ($type === self::TYPE_CONVERSION || $type === self::TYPE_OBLIGATION) {
                    $focus['engagement'][] = $engagement->getId();
                }
            }
        }

        $opportunityIds = array_values(array_unique($opportunityIds));
        sort($opportunityIds);

        return $opportunityIds;
    }

    /**
     * An obligation and the obligations that took its place, one after the
     * other, after a sale changed. A reward worked out again is a new
     * obligation, and the conversion points at the newest.
     *
     * @return non-empty-list<int>
     */
    protected function replacements(int $obligationId): array
    {
        $chain = [$obligationId];

        for ($hop = 0; $hop < self::REPLACEMENT_HOPS; $hop++) {
            $next = null;

            $found = $this->supersessions->andWhere([
                ['column' => 'supersededObligationId', 'operator' => '=', 'value' => end($chain)],
            ], 1, null, 'id', 'DESC');

            foreach ($this->supersessionsOf($found) as $supersession) {
                $next = $supersession->getSupersedingObligationId();
            }

            if ($next === null || in_array($next, $chain, true)) {
                break;
            }

            $chain[] = $next;
        }

        return $chain;
    }

    /**
     * @param array<mixed> $models
     * @return list<ObligationSupersession>
     */
    protected function supersessionsOf(array $models): array
    {
        return array_values(array_filter($models, fn(mixed $model): bool => $model instanceof ObligationSupersession));
    }

    /**
     * What each reward's payout says.
     *
     * @param array<int, Obligation> $obligations
     * @return array<int, Payout> By payout id.
     */
    protected function payoutsOf(array $obligations): array
    {
        $ids = array_values(array_unique(array_filter(array_map(fn(Obligation $obligation): ?int => $obligation->getPayoutId(), array_values($obligations)))));

        return $this->indexed(Payout::class, $ids === [] ? [] : $this->attempt(fn(): array => $this->payouts->findMultiple($ids)));
    }

    /**
     * Each sale's name, amount and refunds, from its lines. One read for the
     * lines and one for the refunds' attributes, however many sales there are.
     *
     * @param list<int> $transactionIds
     * @return array<int, array{name: string|null, moreLines: int, amount: int, currency: string|null, refunded: string|null, orderEnd: string|null, refunds: list<array<string, mixed>>}> By transaction id.
     */
    protected function salesOf(array $transactionIds): array
    {
        if ($transactionIds === []) {
            return [];
        }

        /** @var array<int, list<TransactionDetail>> $lines */
        $lines = [];
        $refundLineIds = [];

        foreach ($this->attempt(fn(): array => $this->details->andWhere([['column' => 'transactionId', 'operator' => 'IN', 'value' => $transactionIds]], self::DETAIL_CAP)) as $line) {
            if ($line instanceof TransactionDetail) {
                $lines[$line->getTransactionId()][] = $line;
                if (RefundLines::isRefund($line->getType())) {
                    $refundLineIds[] = $line->getId();
                }
            }
        }

        $attributes = [];

        foreach ($refundLineIds === [] ? [] : $this->attempt(fn(): array => $this->detailAttributes->andWhere([['column' => 'transactionDetailId', 'operator' => 'IN', 'value' => $refundLineIds]])) as $row) {
            if ($row instanceof TransactionDetailAttribute) {
                $attributes[$row->getTransactionDetailId()][$row->getKey()] = $row->getValue();
            }
        }

        $sales = [];

        foreach ($lines as $transactionId => $own) {
            $sales[$transactionId] = $this->saleOf($own, $attributes);
        }

        return $sales;
    }

    /**
     * @param list<TransactionDetail> $lines
     * @param array<int, array<string, mixed>> $attributes Refund line attributes by line id.
     * @return array{name: string|null, moreLines: int, amount: int, currency: string|null, refunded: string|null, orderEnd: string|null, refunds: list<array<string, mixed>>}
     */
    protected function saleOf(array $lines, array $attributes): array
    {
        $items = [];
        $amount = 0;
        $given = 0;
        $currency = null;
        $refunds = [];
        $newestRefund = 0;
        $orderEnd = null;

        foreach ($lines as $line) {
            $total = (int) ($line->getValue()->getValue() * $line->getQuantity());
            $currency ??= $line->getUnits();

            if (RefundLines::isRefund($line->getType())) {
                $own = $attributes[$line->getId()] ?? [];
                $kind = isset($own[RefundLines::KIND]) ? (string) $own[RefundLines::KIND] : null;
                $key = ($own[RefundLines::REFUND_ID] ?? $line->getId()) . '|' . $kind;
                $refunds[$key] ??= ['id' => $line->getId(), 'value' => 0, 'currency' => $line->getUnits(), 'dateRefunded' => isset($own[RefundLines::REFUNDED_AT]) ? (string) $own[RefundLines::REFUNDED_AT] : null, 'kind' => $kind];
                if ($line->getId() > $newestRefund) {
                    $newestRefund = $line->getId();
                    $orderEnd = $kind;
                }
                // A refund of a discount line is positive, and takes back from what the refund gave.
                $refunds[$key]['value'] -= $total;
                $given -= $total;
                continue;
            }

            $amount += $total;
            if (in_array($line->getType(), RefundLines::ITEM_TYPES, true)) {
                $items[] = $line;
            }
        }

        $first = $items[0] ?? null;

        return [
            'name' => $first === null ? null : ($first->getQuantity() > 1 ? $first->getName() . " \u{00d7}" . $first->getQuantity() : $first->getName()),
            'moreLines' => max(0, count($items) - 1),
            'amount' => $amount,
            'currency' => $currency,
            'refunded' => $given === 0 ? null : ($amount - $given <= 0 ? 'whole' : 'part'),
            'orderEnd' => $orderEnd,
            'refunds' => array_values($refunds),
        ];
    }

    /**
     * The coupon codes used on each opportunity, by opportunity and then by the
     * collaborator who holds the code, newest first. Each keeps the sale it was
     * used on, since one visitor can use a code on one sale and not another.
     *
     * @param list<int> $opportunityIds
     * @return array<int, array<int, list<array{code: string, transactionId: int|null}>>>
     */
    protected function codesOf(array $opportunityIds): array
    {
        $uses = array_values(array_filter(
            $this->attempt(fn(): array => $this->couponUses->andWhere([['column' => 'opportunityId', 'operator' => 'IN', 'value' => $opportunityIds]], self::TRANSACTION_CAP, null, 'id', 'DESC')),
            fn(mixed $use): bool => $use instanceof CouponUse
        ));

        if ($uses === []) {
            return [];
        }

        $ids = array_values(array_unique(array_map(fn(CouponUse $use): int => $use->getCouponId(), $uses)));
        $coupons = $this->indexed(Coupon::class, $this->attempt(fn(): array => $this->coupons->findMultiple($ids)));
        $codes = [];

        foreach ($uses as $use) {
            $coupon = $coupons[$use->getCouponId()] ?? null;

            if ($coupon !== null && $coupon->getHolderId() !== null && $use->getOpportunityId() !== null) {
                $codes[$use->getOpportunityId()][$coupon->getHolderId()][] = ['code' => $coupon->getCode(), 'transactionId' => $use->getTransactionId()];
            }
        }

        return $codes;
    }

    /**
     * The use of a code to show on an engagement's card. Nothing records which
     * engagement a code brought, so this matches by who holds it and by the
     * sale. An engagement with sales shows only a code used on one of them. One
     * with no sale never shows a code used on a sale that another engagement
     * converted. The use says which sale it names, when it names one.
     *
     * @param list<array{code: string, transactionId: int|null}> $uses The holder's uses on the opportunity, newest first.
     * @param list<int> $ownSales The sales this engagement converted.
     * @param list<int> $otherSales The sales other engagements on the opportunity converted.
     * @return array{code: string, transactionId: int|null}|null
     */
    protected function codeFor(array $uses, array $ownSales, array $otherSales): ?array
    {
        foreach ($uses as $use) {
            $sale = $use['transactionId'];
            $matches = $ownSales !== [] ? in_array($sale, $ownSales, true) : !in_array($sale, $otherSales, true);

            if ($matches) {
                return $use;
            }
        }

        return null;
    }

    /**
     * Who made the newest decision on each conversion, from the notes already
     * read: a member, or Siren on its own. The address comes from one read. A
     * note that says neither, such as one older than these markers, names no one.
     *
     * @param array<int, Conversion> $conversions
     * @return array<int, array{kind: string, name: string|null}> By conversion id.
     */
    protected function decidersOf(array $conversions, ReasonNotes $notes): array
    {
        $picked = [];

        foreach (array_keys($conversions) as $conversionId) {
            foreach ($notes->linkedTo('conversion', $conversionId) as $noteId) {
                if (in_array($notes->key($noteId), ['conversion_approved', ...self::REVERSAL_KEYS], true)) {
                    $picked[$conversionId] = $noteId;
                    break;
                }
            }
        }

        $memberIds = [];

        foreach ($picked as $noteId) {
            array_push($memberIds, ...$notes->recordsOf($noteId, ActingMember::SOURCE_TYPE));
        }

        $emails = $memberIds === [] ? [] : $this->members->emailsOfMembers(array_values(array_unique($memberIds)));
        $deciders = [];

        foreach ($picked as $conversionId => $noteId) {
            $memberId = $notes->recordsOf($noteId, ActingMember::SOURCE_TYPE)[0] ?? null;

            if ($memberId !== null) {
                $deciders[$conversionId] = ['kind' => 'member', 'name' => $emails[$memberId] ?? null];
            } elseif (($this->detailsOf($notes, $noteId)['memberEmail'] ?? null) === ActingMember::SYSTEM) {
                $deciders[$conversionId] = ['kind' => 'system', 'name' => null];
            }
        }

        return $deciders;
    }

    /**
     * The distributor each collaborator works through. Only the editions that
     * ship distributors answer, through {@see RecordChainCollaboratorsRead}.
     *
     * @param array<int, Engagement> $shown
     * @return array<int, array{id: int, name: string}> By collaborator id.
     */
    protected function distributorsOf(array $shown): array
    {
        $read = new RecordChainCollaboratorsRead(array_values(array_unique(array_map(fn(Engagement $engagement): int => $engagement->getCollaboratorId(), array_values($shown)))));
        $this->events->broadcast($read);

        return $read->distributors();
    }

    /**
     * Reads something a card shows beside the chain. A site that reads its
     * records from Siren Cloud cannot ask every question, and a card with less
     * on it is better than no chart.
     *
     * @param callable(): array<mixed> $read
     * @return array<mixed>
     */
    protected function attempt(callable $read): array
    {
        try {
            return $read();
        } catch (DatastoreErrorException) {
            return [];
        }
    }

    /**
     * The conversions of one sale on an engagement: the conversion that is not
     * a renewal and the renewals after it. Conversions run oldest first.
     *
     * @param list<Conversion> $conversions
     * @return list<list<Conversion>>
     */
    protected function saleFamilies(array $conversions): array
    {
        $families = [];

        foreach ($conversions as $conversion) {
            if ($families === [] || $conversion->getType() !== self::CONVERSION_RENEWAL) {
                $families[] = [];
            }

            $families[array_key_last($families)][] = $conversion;
        }

        return $families;
    }

    /**
     * @param list<int> $opportunityIds
     * @param list<int> $focusIds
     * @return array<int, Transaction>
     */
    protected function transactionsOf(array $opportunityIds, array $focusIds): array
    {
        $found = $this->indexed(Transaction::class, $this->transactions->andWhere([
            ['column' => 'opportunityId', 'operator' => 'IN', 'value' => $opportunityIds],
        ], self::TRANSACTION_CAP, null, 'id', 'DESC'));

        $missing = array_values(array_diff($focusIds, array_keys($found)));

        foreach ($this->indexed(Transaction::class, $missing === [] ? [] : $this->transactions->findMultiple($missing)) as $id => $transaction) {
            $found[$id] = $transaction;
        }

        return $found;
    }

    /**
     * The engagements to show, with the cap applied to each opportunity.
     *
     * An opportunity over the cap keeps the engagements of the viewed record
     * first, then those that made a sale, and never more than the cap, then
     * fills what room is left with the newest. It counts the sale engagements
     * it had to leave out.
     *
     * @param list<int> $opportunityIds
     * @param array<int, int> $totals Engagement count by opportunity.
     * @param list<int> $focusIds The engagements of the viewed record.
     * @param list<int> $saleIds The engagements that made a sale, the sale on the screen first.
     * @return array{0: array<int, Engagement>, 1: array<int, int>} The engagements, and the sale engagements left out by opportunity.
     */
    protected function engagementsOf(array $opportunityIds, array $totals, array $focusIds, array $saleIds): array
    {
        $shown = [];
        $leftOut = [];
        $over = [];

        foreach ($opportunityIds as $opportunityId) {
            if ($totals[$opportunityId] > self::ENGAGEMENT_CAP) {
                $over[] = $opportunityId;
            }
        }

        $within = array_values(array_diff($opportunityIds, $over));

        if ($within !== []) {
            $shown = $this->indexed(Engagement::class, $this->engagements->andWhere([
                ['column' => 'opportunityId', 'operator' => 'IN', 'value' => $within],
            ]));
        }

        if ($over === []) {
            return [$shown, $leftOut];
        }

        $mustKeep = array_values(array_unique(array_map('intval', [...$focusIds, ...$saleIds])));
        $kept = $this->indexed(Engagement::class, $mustKeep === [] ? [] : $this->engagements->findMultiple($mustKeep));

        foreach ($over as $opportunityId) {
            $must = [];
            foreach ($mustKeep as $id) {
                if (isset($kept[$id]) && $kept[$id]->getOpportunityId() === $opportunityId) {
                    $must[$id] = $kept[$id];
                }
            }

            $take = array_slice($must, 0, self::ENGAGEMENT_CAP, true);
            $saleOnes = array_intersect(array_keys($must), array_map('intval', $saleIds));
            $leftOut[$opportunityId] = count(array_diff($saleOnes, array_keys($take)));

            $room = self::ENGAGEMENT_CAP - count($take);
            $newest = $room <= 0 ? [] : $this->indexed(Engagement::class, $this->engagements->andWhere([
                ['column' => 'opportunityId', 'operator' => '=', 'value' => $opportunityId],
            ], $room + count($take), null, 'dateCreated', 'DESC'));

            foreach ($take as $id => $engagement) {
                $shown[$id] = $engagement;
            }

            foreach ($newest as $id => $engagement) {
                if ($room <= 0) {
                    break;
                }

                if (!isset($take[$id])) {
                    $shown[$id] = $engagement;
                    $room--;
                }
            }
        }

        return [$shown, $leftOut];
    }

    /**
     * @param array<int, Engagement> $shown
     * @return array<int, Collaborator>
     */
    protected function collaboratorsOf(array $shown): array
    {
        $ids = array_values(array_unique(array_map(fn(Engagement $engagement): int => $engagement->getCollaboratorId(), $shown)));

        return $this->indexed(Collaborator::class, $ids === [] ? [] : $this->collaborators->findMultiple($ids));
    }

    /**
     * @param array<int, Engagement> $shown
     * @return array<int, Program>
     */
    protected function programsOf(array $shown): array
    {
        $ids = array_values(array_unique(array_map(fn(Engagement $engagement): int => $engagement->getProgramId(), $shown)));

        return $this->indexed(Program::class, $ids === [] ? [] : $this->programs->findMultiple($ids));
    }

    /**
     * @param array<int, Engagement> $shown
     * @param array<int, Transaction> $transactions
     * @param array<int, Conversion> $conversions
     * @param array<int, Obligation> $obligations
     * @param array<int, Collaborator> $collaborators
     * @param array<int, Program> $programs
     * @param int|null $scope The sale the screen is about, or null when it is about an engagement.
     * @param list<string> $readable
     * @param array{payouts: array<int, Payout>, sales: array<int, array<string, mixed>>, codes: array<int, array<int, list<array{code: string, transactionId: int|null}>>>, deciders: array<int, array<string, mixed>>, manualReasons: array<int, array<string, mixed>>, via: array<int, array{id: int, name: string}>, failures: array<int, array<string, mixed>>, failureNotes: array<int, int>} $extras
     * @return array<string, mixed>
     */
    protected function chain(
        Opportunity $opportunity,
        int $total,
        int $salesLeftOut,
        array $shown,
        array $transactions,
        array $conversions,
        array $obligations,
        array $collaborators,
        array $programs,
        ReasonNotes $nearMisses,
        ReasonNotes $reversals,
        ?int $scope,
        array $readable,
        array $extras
    ): array {
        $showTransactions = in_array('transaction', $readable, true);
        $showObligations = in_array('obligation', $readable, true);

        $own = array_filter($shown, fn(Engagement $engagement): bool => $engagement->getOpportunityId() === $opportunity->getId());
        uasort($own, fn(Engagement $a, Engagement $b): int => [$a->getCreatedDate()->getTimestamp(), $a->getId()] <=> [$b->getCreatedDate()->getTimestamp(), $b->getId()]);

        $rows = [];
        $pathConversions = [];
        // What the path draws: the scoped conversions, and the rest of their sale's family.
        $pathDrawn = [];
        // The sale each renewal renews, by the renewal's transaction id.
        $renewalOf = [];
        // The transactions the families bring onto a screen about one sale.
        $familySales = [];
        $tooLate = 0;
        $saleDate = $scope !== null && isset($transactions[$scope]) ? $transactions[$scope]->getCreatedDate() : null;

        foreach ($own as $engagementId => $engagement) {
            $mine = array_values(array_filter(
                $conversions,
                fn(Conversion $conversion): bool => $conversion->getEngagementId() === $engagementId && ($scope === null || $conversion->getTransactionId() === $scope)
            ));
            usort($mine, fn(Conversion $a, Conversion $b): int => $a->getId() <=> $b->getId());

            // An engagement made after the sale never competed for it.
            if ($saleDate !== null && $mine === [] && $engagement->getCreatedDate() > $saleDate) {
                unset($own[$engagementId]);
                $tooLate++;
                continue;
            }

            $pathConversions[$engagementId] = $mine;

            $everyConversion = array_values(array_filter($conversions, fn(Conversion $conversion): bool => $conversion->getEngagementId() === $engagementId));
            usort($everyConversion, fn(Conversion $a, Conversion $b): int => $a->getId() <=> $b->getId());
            $pathDrawn[$engagementId] = $mine;

            // Two sales on one engagement leave no way to tell which one a renewal renews, so it names neither.
            $sales = array_filter($everyConversion, fn(Conversion $conversion): bool => $conversion->getType() !== self::CONVERSION_RENEWAL);

            foreach ($this->saleFamilies($everyConversion) as $family) {
                $original = $family[0]->getType() === self::CONVERSION_RENEWAL || count($sales) > 1 ? null : $family[0]->getTransactionId();

                foreach ($family as $member) {
                    if ($member->getType() === self::CONVERSION_RENEWAL && $member->getTransactionId() !== null && $original !== null) {
                        $renewalOf[$member->getTransactionId()] = $original;
                    }
                }

                if ($scope !== null && array_filter($family, fn(Conversion $member): bool => $member->getTransactionId() === $scope) !== []) {
                    $pathDrawn[$engagementId] = $family;
                    foreach ($family as $member) {
                        $familySales[(int) $member->getTransactionId()] = true;
                    }
                }
            }

            $standing = false;
            $undone = false;
            foreach ($mine as $conversion) {
                $standing = $standing || $this->standing($conversion, $obligations);
                $undone = $undone || $this->reversed($conversion, $obligations);
            }

            // The sale is over once the screen is about one, so an engagement that did not win it did not.
            $state = $standing ? self::PATH_WON
                : ($undone ? self::PATH_REVERSED
                : ($engagement->getStatus() === 'active' && $scope === null ? self::PATH_OPEN : self::PATH_LOST));

            $rows[$engagementId] = $state;
        }

        $picked = [];
        $reasonNoteIds = [];
        $conversionNotes = [];
        // Why each path earned nothing on the sale it's drawn for, and each sale no conversion came from.
        $notCredited = [];
        $saleNotCredited = $scope === null ? $this->notCreditedSales($opportunity, $own, $transactions, $conversions, $obligations) : [];
        // Notes the records have since overtaken. The activity keeps them, and the chart doesn't repeat them.
        $overtaken = [];
        $scopedSale = $scope !== null && ($transactions[$scope] ?? null)?->getOpportunityId() === $opportunity->getId() ? $transactions[$scope] : null;

        foreach ($saleNotCredited as $transactionId => $sale) {
            foreach ($nearMisses->linkedTo('transaction', $transactionId) as $noteId) {
                if ($this->overtaken($nearMisses->key($noteId), $sale['reason'])) {
                    $overtaken[$noteId] = true;
                }
            }
        }

        foreach ($own as $engagementId => $engagement) {
            $state = $rows[$engagementId];
            $mine = $pathConversions[$engagementId];

            if ($state === self::PATH_LOST) {
                $picked[$engagementId] = $this->reasonOf($engagementId, $mine, $nearMisses, $scope);
                $why = $mine === [] && $scopedSale !== null ? $this->whyNotCredited($engagement, $scopedSale, $transactions, $conversions, $obligations) : null;

                if ($why !== null) {
                    $notCredited[$engagementId] = $why;
                }

                if ($why !== null && isset($picked[$engagementId]) && $this->overtaken($nearMisses->key($picked[$engagementId]), $why)) {
                    $overtaken[$picked[$engagementId]] = true;
                    unset($picked[$engagementId]);
                }
            } elseif ($state === self::PATH_REVERSED) {
                $picked[$engagementId] = $this->reversalOf($mine, $obligations, $reversals, $scope);
            } elseif ($state === self::PATH_WON) {
                $picked[$engagementId] = $this->afterPayoutOf($mine, $obligations, $reversals, $scope);
            }

            if (isset($picked[$engagementId])) {
                $reasonNoteIds[] = $picked[$engagementId];
            }

            // Each card that stops says why by itself, so one path can hold a rejected sale and a standing renewal.
            foreach ($pathDrawn[$engagementId] as $conversion) {
                $note = match (true) {
                    $this->reversed($conversion, $obligations) => $this->reversalOf([$conversion], $obligations, $reversals, $scope),
                    $this->afterPayout($conversion, $obligations) => $this->afterPayoutOf([$conversion], $obligations, $reversals, $scope),
                    $conversion->hasWon() => null,
                    default => $this->reasonOf($engagementId, [$conversion], $nearMisses, $conversion->getTransactionId()),
                };

                if ($note !== null) {
                    $conversionNotes[$conversion->getId()] = $note;
                    $reasonNoteIds[] = $note;
                }
            }
        }

        // Near misses on the opportunity that no path carries, such as a visit through a paused program.
        $others = [];
        foreach ($nearMisses->linkedTo('opportunity', $opportunity->getId()) as $noteId) {
            $about = $nearMisses->recordsOf($noteId, 'transaction');

            if (isset($overtaken[$noteId]) || in_array($noteId, $picked, true) || in_array($noteId, $conversionNotes, true) || ($scope !== null && $about !== [] && !in_array($scope, $about, true))) {
                continue;
            }

            if (count($others) < self::OTHER_REASON_LIMIT) {
                $others[] = $noteId;
            }
        }

        $words = $this->reasons->describe($nearMisses, [...$reasonNoteIds, ...$others]) + $this->reasons->describe($reversals, $reasonNoteIds);

        $paths = [];
        $chainEndings = [];
        $winners = [];
        $undoneIds = [];
        $anyOpen = false;
        $usedTransactions = [];
        $usedPayouts = [];

        foreach ($own as $engagementId => $engagement) {
            $state = $rows[$engagementId];
            $mine = $pathConversions[$engagementId];

            if ($state === self::PATH_WON) {
                $winners[] = $engagementId;
            } elseif ($state === self::PATH_REVERSED) {
                $undoneIds[] = $engagementId;
            }
            $anyOpen = $anyOpen || $state === self::PATH_OPEN;

            $conversionRows = [];
            $obligationRows = [];
            $endings = [];

            foreach ($pathDrawn[$engagementId] as $conversion) {
                $endings[$conversion->getId()] = $this->ending($conversion, $obligations, $reversals);

                $transactionId = $conversion->getTransactionId();
                $obligationId = $conversion->getObligationId();

                if ($transactionId !== null) {
                    $usedTransactions[$transactionId] = true;
                }

                $conversionRows[] = [
                    'id' => $conversion->getId(),
                    'type' => $conversion->getType(),
                    'status' => $conversion->getStatus(),
                    'dateCreated' => $this->date($conversion->getCreatedDate()),
                    'transactionId' => $showTransactions ? $transactionId : null,
                    'obligationId' => $showObligations && isset($obligations[$obligationId ?? 0]) ? $obligationId : null,
                    'won' => $this->standing($conversion, $obligations),
                    'reversed' => $this->reversed($conversion, $obligations),
                    'ending' => $endings[$conversion->getId()],
                    'orderEnd' => $extras['sales'][$transactionId ?? 0]['orderEnd'] ?? null,
                    'wonNothing' => $conversion->wonZeroReward(),
                    'decidedBy' => $extras['deciders'][$conversion->getId()] ?? null,
                    'manualReason' => $extras['manualReasons'][$conversion->getId()] ?? null,
                    'reason' => isset($conversionNotes[$conversion->getId()]) ? ($words[$conversionNotes[$conversion->getId()]] ?? null) : null,
                ];

                if ($showObligations && $obligationId !== null && isset($obligations[$obligationId])) {
                    $obligation = $obligations[$obligationId];
                    $payoutId = $obligation->getPayoutId();
                    if ($payoutId !== null && isset($extras['payouts'][$payoutId])) {
                        $usedPayouts[$payoutId] = true;
                    }
                    $obligationRows[] = [
                        'id' => $obligation->getId(),
                        'status' => $obligation->getStatus(),
                        'conversionId' => $conversion->getId(),
                        'dateCreated' => $this->date($obligation->getCreatedDate()),
                        'value' => $obligation->getValue(),
                        'currency' => $obligation->getAwardType(),
                        'payoutId' => $payoutId !== null && isset($extras['payouts'][$payoutId]) ? $payoutId : null,
                    ];
                }
            }

            $collaborator = $collaborators[$engagement->getCollaboratorId()] ?? null;
            $program = $programs[$engagement->getProgramId()] ?? null;
            $reason = isset($picked[$engagementId]) ? ($words[$picked[$engagementId]] ?? null) : null;
            $pathEnding = $state === self::PATH_REVERSED ? $this->pathEnding($mine, $endings, $scope) : null;
            $codeUse = $this->codeFor(
                $extras['codes'][$opportunity->getId()][$engagement->getCollaboratorId()] ?? [],
                array_values(array_filter(array_map(fn(Conversion $conversion): ?int => $conversion->getEngagementId() === $engagementId ? $conversion->getTransactionId() : null, array_values($conversions)))),
                array_values(array_filter(array_map(fn(Conversion $conversion): ?int => $conversion->getEngagementId() !== $engagementId && isset($own[$conversion->getEngagementId()]) ? $conversion->getTransactionId() : null, array_values($conversions))))
            );

            if ($pathEnding !== null) {
                $chainEndings[$pathEnding] = true;
            }

            $paths[] = [
                'engagement' => [
                    'id' => $engagementId,
                    'status' => $engagement->getStatus(),
                    'dateCreated' => $this->date($engagement->getCreatedDate()),
                    'dateModified' => $this->date($engagement->getModifiedDate()),
                    'collaborator' => [
                        'id' => $engagement->getCollaboratorId(),
                        'name' => $this->collaboratorLabels->label($collaborator, $engagement->getCollaboratorId()),
                    ],
                    'program' => [
                        'id' => $engagement->getProgramId(),
                        'name' => $this->programLabels->label($program, $engagement->getProgramId()),
                    ],
                    'couponCode' => $codeUse['code'] ?? null,
                    'couponCodeSale' => $codeUse['transactionId'] ?? null,
                    'via' => $extras['via'][$engagement->getCollaboratorId()] ?? null,
                ],
                'state' => $state,
                'ending' => $pathEnding,
                'conversions' => $conversionRows,
                'obligations' => $obligationRows,
                'reason' => $reason,
                'notCredited' => $notCredited[$engagementId] ?? null,
            ];
        }

        $transactionRows = [];
        if ($showTransactions) {
            foreach ($transactions as $transaction) {
                if ($scope !== null && $transaction->getId() !== $scope && !isset($familySales[$transaction->getId()])) {
                    continue;
                }

                // A transaction belongs here when it was recorded on this opportunity or a path here converted it.
                if ($transaction->getOpportunityId() !== $opportunity->getId() && !isset($usedTransactions[$transaction->getId()])) {
                    continue;
                }

                $transactionRows[] = [
                    ...$this->saleRow($transaction, $extras['sales'], $renewalOf[$transaction->getId()] ?? null),
                    'notCredited' => $saleNotCredited[$transaction->getId()] ?? null,
                ];
            }
            usort($transactionRows, fn(array $a, array $b): int => $a['id'] <=> $b['id']);
        }

        $payoutRows = [];
        foreach (array_keys($usedPayouts) as $payoutId) {
            $payout = $extras['payouts'][$payoutId];
            $payoutRows[] = [
                'id' => $payout->getId(),
                'fulfillmentId' => $payout->getFulfillmentId(),
                'status' => $payout->getStatus(),
                'value' => $payout->getValue(),
                'currency' => $payout->getCurrency(),
                'failureReason' => $payout->getStatus() === 'failed' ? $payout->getFailureReason() : null,
                'failureNote' => $extras['failures'][$extras['failureNotes'][$payout->getId()] ?? 0] ?? null,
                'waitingReason' => $payout->isWaitingOnCollaborator() ? $payout->getWaitingReason() : null,
                'datePaid' => $this->date($payout->getPaidDate()),
            ];
        }

        return [
            'opportunity' => [
                'id' => $opportunity->getId(),
                'status' => $opportunity->getStatus(),
                'dateCreated' => $this->date($opportunity->getCreatedDate()),
                'lastTriggered' => $this->date($opportunity->getLastTriggered()),
            ],
            'outcome' => $winners !== [] ? self::OUTCOME_WON : ($undoneIds !== [] ? self::OUTCOME_REVERSED : ($anyOpen ? self::OUTCOME_OPEN : self::OUTCOME_NONE)),
            // How the wins ended, for a chain whose every win ended.
            'ending' => $winners !== [] || $chainEndings === [] ? null : (count($chainEndings) === 1 ? (string) array_key_first($chainEndings) : self::ENDING_MIXED),
            'winningEngagementIds' => $winners,
            'reversedEngagementIds' => $undoneIds,
            'engagementTotal' => $total,
            'capped' => $total > count($own) + $tooLate,
            'rewardsShown' => $showObligations,
            'salesLeftOut' => $salesLeftOut,
            'paths' => $paths,
            'transactions' => $transactionRows,
            'payouts' => $payoutRows,
            'otherReasons' => array_values(array_filter(array_map(fn(int $noteId): ?array => $words[$noteId] ?? null, $others))),
        ];
    }

    /**
     * What a member wrote when rejecting each conversion. The words sit in a
     * handwritten note, and the note that records the rejection shows them,
     * so a link to them goes to that note.
     *
     * @param array<int, Conversion> $conversions
     * @return array<int, array{noteId: int, key: string, text: string, dateCreated: string|null, records: list<array{type: string, id: int}>}>
     */
    protected function manualReasonsOf(array $conversions, ReasonNotes $reversals): array
    {
        $rejections = [];

        foreach ($conversions as $conversionId => $conversion) {
            foreach ($reversals->linkedTo('conversion', $conversionId) as $noteId) {
                if ($reversals->key($noteId) === self::REJECTED_KEY) {
                    $rejections[$noteId] = $conversionId;
                    break;
                }
            }
        }

        if ($rejections === []) {
            return [];
        }

        $written = $this->reasons->find(['conversion' => array_values($rejections)], [HandwrittenNote::KEY]);
        $reasons = [];

        foreach (array_unique($rejections) as $conversionId) {
            foreach ($written->linkedTo('conversion', $conversionId) as $noteId) {
                $forRejections = array_intersect($written->recordsOf($noteId, HandwrittenNote::REASON_FOR_SOURCE_TYPE), array_keys($rejections, $conversionId, true));
                $note = $forRejections === [] ? null : $written->note($noteId);
                $body = $note === null ? '' : (string) $note->getBody();

                if ($note !== null && $body !== '') {
                    $labels = [];

                    foreach (HandwrittenNote::tokensIn($body) as $token) {
                        $labels[$token['sourceType'] . ':' . $token['sourceId']] = HandwrittenNote::fallbackLabel($token['sourceType'], $token['sourceId']);
                    }

                    $reasons[$conversionId] = [
                        'noteId' => (int) reset($forRejections),
                        'key' => self::REJECTED_KEY,
                        'text' => HandwrittenNote::plain($body, $labels),
                        'dateCreated' => $this->date($note->getCreatedDate()),
                        'records' => [['type' => 'conversion', 'id' => $conversionId]],
                    ];
                    break;
                }
            }
        }

        return $reasons;
    }

    /**
     * Why an engagement earned nothing on a sale it has no conversion on, from
     * what the records say now. Each answer is only what they show, and says
     * nothing of what they can't, such as when an engagement ended.
     *
     * @param array<int, Transaction> $transactions
     * @param array<int, Conversion> $conversions
     * @param array<int, Obligation> $obligations
     * @return string|null One of the reasons on this class's docblock, or null when the records don't say.
     */
    protected function whyNotCredited(Engagement $engagement, Transaction $sale, array $transactions, array $conversions, array $obligations): ?string
    {
        if ($engagement->getStatus() === 'active') {
            return SaleIngestion::REASON_NOT_AWARDED;
        }

        if ($engagement->getStatus() !== 'complete') {
            return SaleIngestion::REASON_ENGAGEMENT_ENDED;
        }

        $earlier = [];
        $later = false;
        $saleOrder = [$sale->getCreatedDate()->getTimestamp(), $sale->getId()];

        foreach ($conversions as $conversion) {
            $other = $transactions[$conversion->getTransactionId() ?? 0] ?? null;

            if ($other === null || $conversion->getEngagementId() !== $engagement->getId() || $other->getId() === $sale->getId()) {
                continue;
            }

            if ([$other->getCreatedDate()->getTimestamp(), $other->getId()] < $saleOrder) {
                $earlier[] = $conversion;
            } else {
                $later = true;
            }
        }

        if ($earlier === []) {
            return $later ? self::NOT_CREDITED_USED_LATER : null;
        }

        $reversed = false;

        foreach ($earlier as $conversion) {
            if ($this->standing($conversion, $obligations) && !$conversion->wonZeroReward()) {
                return SaleIngestion::REASON_ENGAGEMENT_USED;
            }

            $reversed = $reversed || $this->reversed($conversion, $obligations);
        }

        return $reversed ? self::NOT_CREDITED_REWARD_ENDED : self::NOT_CREDITED_NO_REWARD;
    }

    /**
     * Why each sale on an opportunity that no conversion came from earned
     * nothing, for a chart about no sale in particular. Engagements made after
     * the sale never competed for it. Where the engagements differ, the answer
     * is the one sale ingestion would give: active first, then used, then ended.
     *
     * @param array<int, Engagement> $own
     * @param array<int, Transaction> $transactions
     * @param array<int, Conversion> $conversions
     * @param array<int, Obligation> $obligations
     * @return array<int, array{reason: string, engagementIds: list<int>}> By transaction id.
     */
    protected function notCreditedSales(Opportunity $opportunity, array $own, array $transactions, array $conversions, array $obligations): array
    {
        $converted = array_flip(array_filter(array_map(fn(Conversion $conversion): ?int => $conversion->getTransactionId(), array_values($conversions))));
        $sales = [];

        foreach ($transactions as $transactionId => $sale) {
            if (isset($converted[$transactionId]) || $sale->getOpportunityId() !== $opportunity->getId()) {
                continue;
            }

            $byReason = [];

            foreach ($own as $engagementId => $engagement) {
                $why = $engagement->getCreatedDate() > $sale->getCreatedDate() ? null : $this->whyNotCredited($engagement, $sale, $transactions, $conversions, $obligations);

                if ($why !== null) {
                    $byReason[$why][] = $engagementId;
                }
            }

            foreach ([SaleIngestion::REASON_NOT_AWARDED, SaleIngestion::REASON_ENGAGEMENT_USED, self::NOT_CREDITED_REWARD_ENDED, self::NOT_CREDITED_NO_REWARD, self::NOT_CREDITED_USED_LATER, SaleIngestion::REASON_ENGAGEMENT_ENDED] as $reason) {
                if (isset($byReason[$reason])) {
                    $sales[$transactionId] = ['reason' => $reason, 'engagementIds' => $byReason[$reason]];
                    break;
                }
            }
        }

        return $sales;
    }

    /**
     * Whether a note about a sale that earned nothing says what the records no
     * longer do. Any other note says something these can't, so it stands.
     */
    protected function overtaken(string $key, string $why): bool
    {
        return in_array($why, self::OVERTAKEN_BY[$key] ?? [], true);
    }

    /**
     * The note that says why a path did not win the sale, as a note id.
     *
     * Notes are ranked by the sale they are about, and the newest only breaks
     * a tie.
     *  1. A note linked to the sale the screen shows.
     *  2. A note linked to one of the path's own conversions.
     *  3. An engagement note linked to a sale the path converted.
     *  4. An engagement note linked to no sale.
     *  5. The note that a sale came after the engagement had ended, which says
     *     less than any note above, so it only stands in when there is no other.
     *  6. An engagement note linked to another sale, only for a path with no
     *     sale of its own and a screen about no sale in particular. A path
     *     that converted a sale, or a screen about one, never shows a note
     *     about another sale.
     *
     * @param list<Conversion> $conversions The path's conversions.
     */
    protected function reasonOf(int $engagementId, array $conversions, ReasonNotes $notes, ?int $scope): ?int
    {
        $ownConversionNotes = [];
        $ownSales = [];

        foreach ($conversions as $conversion) {
            array_push($ownConversionNotes, ...$notes->linkedTo('conversion', $conversion->getId()));

            if ($conversion->getTransactionId() !== null) {
                $ownSales[] = $conversion->getTransactionId();
            }
        }

        $ranked = [];

        foreach (array_unique([...$notes->linkedTo('engagement', $engagementId), ...$ownConversionNotes]) as $noteId) {
            $about = $notes->recordsOf($noteId, 'transaction');

            if ($notes->key($noteId) === self::ENDED_ENGAGEMENT_KEY) {
                // It only says the engagement had ended. The note that ended it says why.
                $tier = $scope !== null && in_array($scope, $about, true) || array_intersect($about, $ownSales) !== [] || $about === [] ? 5 : ($ownSales === [] && $scope === null ? 6 : null);

                if ($tier === null) {
                    continue;
                }
            } elseif ($scope !== null && in_array($scope, $about, true)) {
                $tier = 1;
            } elseif (in_array($noteId, $ownConversionNotes, true)) {
                $tier = 2;
            } elseif (array_intersect($about, $ownSales) !== []) {
                $tier = 3;
            } elseif ($about === []) {
                $tier = 4;
            } elseif ($ownSales === [] && $scope === null) {
                $tier = 6;
            } else {
                continue;
            }

            $ranked[$noteId] = $tier;
        }

        return $this->best($ranked);
    }

    /**
     * The note that says why a win ended, such as a refund or a rejection,
     * on the path's conversions whose win no longer stands. The reversal of the sale
     * on the screen comes first.
     *
     * @param list<Conversion> $conversions
     * @param array<int, Obligation> $obligations
     */
    protected function reversalOf(array $conversions, array $obligations, ReasonNotes $notes, ?int $scope): ?int
    {
        $ranked = [];

        foreach ($conversions as $conversion) {
            if (!$this->reversed($conversion, $obligations)) {
                continue;
            }

            foreach ($notes->linkedTo('conversion', $conversion->getId()) as $noteId) {
                // An approval note says how the win began, not why it ended.
                if (!in_array($notes->key($noteId), [...self::REVERSAL_KEYS, self::PARTIAL_REFUND_KEY], true)) {
                    continue;
                }

                $ranked[$noteId] = $scope !== null && $conversion->getTransactionId() === $scope ? 1 : 2;
            }
        }

        return $this->best($ranked);
    }

    /**
     * The note that says a refund came after a winning reward was in a sent
     * payout, so the reward stayed. It is on the path's conversion for a
     * refund of the whole order, and on the sale for a refund of part of it.
     *
     * @param list<Conversion> $conversions
     * @param array<int, Obligation> $obligations
     */
    protected function afterPayoutOf(array $conversions, array $obligations, ReasonNotes $notes, ?int $scope): ?int
    {
        $ranked = [];

        foreach ($conversions as $conversion) {
            if (!$this->afterPayout($conversion, $obligations)) {
                continue;
            }

            foreach ([['conversion', $conversion->getId(), 1], ['transaction', (int) $conversion->getTransactionId(), 2]] as [$type, $id, $tier]) {
                foreach ($notes->linkedTo($type, $id) as $noteId) {
                    if ($notes->key($noteId) === self::AFTER_PAYOUT_KEY) {
                        $ranked[$noteId] = $tier;
                    }
                }
            }
        }

        return $this->best($ranked);
    }

    /**
     * The best note of those ranked, a lower tier first and the newest on a tie.
     *
     * @param array<int, int> $ranked Tier by note id.
     */
    protected function best(array $ranked): ?int
    {
        if ($ranked === []) {
            return null;
        }

        uksort($ranked, fn(int $a, int $b): int => [$ranked[$a], $b] <=> [$ranked[$b], $a]);

        return array_key_first($ranked);
    }

    protected function date(?DateTime $date): ?string
    {
        return $this->dates->getDateStringOrNull($date);
    }

    /**
     * @template T of object
     * @param class-string<T> $class
     * @return T
     * @throws RecordNotFoundException
     */
    protected function found(string $class, DataModel $model): object
    {
        if (!$model instanceof $class) {
            throw new RecordNotFoundException('No record found.');
        }

        return $model;
    }

    /**
     * Models of one class by id. A datastore answers with models of its own
     * class, and anything else it sent back would be left out.
     *
     * @template T of HasSingleIntIdentity
     * @param class-string<T> $class
     * @param array<mixed> $models
     * @return array<int, T>
     */
    protected function indexed(string $class, array $models): array
    {
        $indexed = [];

        foreach ($models as $model) {
            if ($model instanceof $class) {
                $indexed[$model->getId()] = $model;
            }
        }

        return $indexed;
    }
}
