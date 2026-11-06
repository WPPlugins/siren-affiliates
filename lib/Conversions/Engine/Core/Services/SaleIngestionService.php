<?php

namespace Siren\Conversions\Engine\Core\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DuplicateEntryException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Commerce\Events\SaleTriggered;
use Siren\Core\Interfaces\UnitOfWork;
use Siren\Conversions\Core\Datastores\Conversion\Interfaces\ConversionDatastore;
use Siren\Conversions\Core\Interfaces\SaleIngestion;
use Siren\Conversions\Core\Models\Conversion;
use Siren\Engagements\Core\Datastores\Engagement\Interfaces\EngagementDatastore;
use Siren\Mappings\Core\Datastores\Mapping\Interfaces\MappingDatastore;
use Siren\Opportunities\Core\Datastores\Opportunity\Interfaces\OpportunityDatastore;
use Siren\Programs\Core\Services\ProgramsFromConversionTypeService;
use Siren\Transactions\Core\Events\TransactionCreated;
use Siren\Transactions\Core\Models\Transaction;
use Siren\Transactions\Core\Services\TransactionCompletionService;

/**
 * Ingests a sale reported from outside the site's own integrations, such as
 * the REST API or an inbound store webhook, and says what came of it.
 *
 * Every sale is recorded. Its transaction and its customer are written
 * whether or not the sale has an opportunity, and whether or not a program
 * takes sales, because a store's sales are Siren data: some distributions
 * pay on a store's total sales, and a merchant can credit a sale by hand
 * later (Conversation 9842). Programs decide only what the sale earns.
 *
 *  - A sale whose order already has a transaction is not raised again. Webhook
 *    senders retry, and a store may report one order on both "processing"
 *    and "completed", so a replay must record nothing and return the first
 *    result.
 *  - Two deliveries of one order arriving together are the same case. Each
 *    claims the order before it raises anything, and the claim's unique key
 *    lets one through. That one announces the sale, scores it and records
 *    it. The other raises nothing, waits for the first to finish, and answers
 *    "duplicate" with the first one's transaction id. A duplicate always
 *    names its transaction.
 *  - A sale with no opportunity is recorded and earns nothing. So is a sale
 *    whose tracking id names no opportunity Siren has: a bad id never costs
 *    the merchant the sale.
 *  - A sale that is recorded and earns nothing answers `recorded` and says
 *    why: it had no opportunity, its tracking id named none, no program
 *    takes sales, or what its opportunity's engagements say. An engagement
 *    is spent by the first conversion it earns, so a second purchase by the
 *    same visitor earns nothing unless a new visit, a coupon or a
 *    repeat-sales program gave the opportunity a fresh engagement.
 *  - A sale answers `ignored` only when no transaction could be written at
 *    all, such as when a listener refused its lines.
 *
 * A reported sale is a paid sale, so once it is recorded the transaction is
 * announced as complete. That is what applies a program's auto-approve
 * setting and fires the `transaction.completed` webhook.
 */
class SaleIngestionService implements SaleIngestion
{
    /**
     * The mapping type of an order claim. A claim maps no record. It is a row
     * whose unique key says "a delivery of this order is being ingested, or
     * was".
     */
    public const CLAIM_LOCAL_TYPE = 'sale_claim';

    /**
     * How many times, and how far apart, the holder of a claim is looked for
     * on a platform with no database transaction around the sale. Two
     * seconds in all, which is longer than a sale takes to record.
     */
    protected const HOLDER_READ_ATTEMPTS = 10;
    protected const HOLDER_READ_INTERVAL_MICROSECONDS = 200000;

    public function __construct(
        protected EventStrategy $events,
        protected OpportunityDatastore $opportunities,
        protected ConversionDatastore $conversions,
        protected TransactionCompletionService $completion,
        protected LoggerStrategy $logger,
        protected MappingDatastore $mappings,
        protected EngagementDatastore $engagements,
        protected UnitOfWork $unitOfWork,
        protected ProgramsFromConversionTypeService $programs
    ) {
    }

    /**
     * @param bool $completeWhenRecorded Announce the transaction as complete once it is recorded.
     *        A sale reported over the sale endpoint is a paid sale, so this is the default. A
     *        sale a connected site forwards can be an order that is not paid yet, and the site
     *        forwards the completion as its own event when it is, so that path passes false.
     * @return array{status: string, created: bool, transactionId: int|null, conversions: array<int, array{id: int, status: string}>, message: string, reason?: string}
     */
    public function ingest(SaleTriggered $sale, bool $completeWhenRecorded = true): array
    {
        $existing = $this->completion->findByBinding($sale->getBindingId(), $sale->getBindingDataType());

        if ($existing !== null) {
            return $this->result(
                self::STATUS_DUPLICATE,
                false,
                $existing,
                'This sale was already recorded. Nothing new was created.'
            );
        }

        // A tracking id that names no opportunity Siren has is recorded as a
        // sale with none. The sale is the store's, and a bad id must not
        // lose it.
        $unknownTrackingId = $sale->hasOpportunity() && !$this->opportunityExists((int) $sale->getOpportunityId());

        if ($unknownTrackingId) {
            $sale = $sale->withoutOpportunity();
        }

        // Claim the order before anything is announced. Raising the sale
        // fires the sale.created webhook and scores distributor metrics
        // before the transaction is written, so two deliveries arriving
        // together used to do both twice, and only then did one of them lose
        // the race for the transaction. The claim is the first write, and its
        // unique key lets one delivery through. The other waits for the first
        // to finish, finds its transaction, and reports a duplicate having
        // raised nothing.
        if (!$this->claimOrder($sale)) {
            $holder = $this->awaitHolder($sale);

            if ($holder !== null) {
                return $this->result(
                    self::STATUS_DUPLICATE,
                    false,
                    $holder,
                    'This sale was already recorded. Nothing new was created.'
                );
            }

            // A claim with no transaction behind it is left over: the order's
            // transaction was deleted after it was recorded. Replace the
            // claim and carry on. When that fails too, another delivery took
            // the order in the meantime, and it does the recording.
            $this->releaseClaim($sale);

            if (!$this->claimOrder($sale)) {
                $holder = $this->awaitHolder($sale);

                // A duplicate always names the transaction it duplicates. A
                // sender that is told "duplicate" stops sending, so answering
                // that without a transaction to point at would let a sale go
                // unrecorded and unnoticed. Failing instead undoes this
                // delivery and tells the sender to send it again.
                if ($holder === null) {
                    throw new DatastoreErrorException(
                        'Another delivery holds this order and its transaction cannot be read yet.'
                    );
                }

                return $this->result(
                    self::STATUS_DUPLICATE,
                    false,
                    $holder,
                    'This sale was already recorded. Nothing new was created.'
                );
            }
        }

        $recorded = $this->broadcastAndCaptureTransaction($sale);

        $transaction = $this->completion->findByBinding($sale->getBindingId(), $sale->getBindingDataType());

        if ($transaction === null) {
            // Nothing was recorded, so the order is not taken. Give the claim
            // back, or a later delivery would find it held by nobody.
            $this->releaseClaim($sale);

            return $this->result(
                self::STATUS_IGNORED,
                false,
                null,
                'The sale could not be recorded, so nothing was saved. It is safe to send it again.'
            );
        }

        // The order has a transaction, and this delivery did not make it.
        // Another delivery of the same order passed the look above at the
        // same moment and won the insert. That one completes the transaction
        // and reports it as created. This one is a replay like any other.
        if ($recorded === null || $recorded->getId() !== $transaction->getId()) {
            return $this->result(
                self::STATUS_DUPLICATE,
                false,
                $transaction,
                'This sale was already recorded. Nothing new was created.'
            );
        }

        // The sender reports a sale once it is paid, so the transaction is
        // complete now. This runs after the conversions exist, because
        // auto-approval looks them up by transaction.
        if ($completeWhenRecorded) {
            $this->completion->complete($transaction);
        }

        $conversions = $this->conversionsFor($transaction);

        if (!empty($conversions)) {
            return $this->result(
                self::STATUS_CREATED,
                true,
                $transaction,
                'The sale was recorded and attributed.',
                $conversions
            );
        }

        // Recorded, and nothing was earned. Say why, because the commonest
        // cause looks like a fault from outside: a second purchase by a
        // visitor whose referral has already paid.
        [$reason, $message] = $this->whyNothingWasEarned($sale, $unknownTrackingId);

        return $this->result(self::STATUS_RECORDED, true, $transaction, $message, $conversions) + ['reason' => $reason];
    }

    /**
     * Works out why a recorded sale earned no conversion.
     *
     * @return array{0: string, 1: string} The reason code and the message.
     */
    protected function whyNothingWasEarned(SaleTriggered $sale, bool $unknownTrackingId): array
    {
        if ($unknownTrackingId) {
            return [
                self::REASON_UNKNOWN_TRACKING_ID,
                'The sale was recorded. Nothing was awarded because its tracking id does not match an opportunity Siren has.',
            ];
        }

        $opportunityId = $sale->getOpportunityId();

        if ($opportunityId === null) {
            return [
                self::REASON_NO_OPPORTUNITY,
                'The sale was recorded. Nothing was awarded because nothing ties it to a referral.',
            ];
        }

        if (!$this->aProgramTakesSales()) {
            return [
                self::REASON_NO_PROGRAM,
                'The sale was recorded. Nothing was awarded because no active program accepts sales.',
            ];
        }

        return $this->whyNothingWasAwarded($opportunityId);
    }

    /**
     * Whether an active program takes sales. A failed read counts as yes, so
     * the answer falls back to what the engagements say.
     */
    protected function aProgramTakesSales(): bool
    {
        try {
            return $this->programs->getProgramsForConversionType('sale') !== [];
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);

            return true;
        }
    }

    /**
     * The answer for a sale whose order was recorded before, through another
     * path than this service's own look, such as a connected site's order
     * recorded under its plain type before the site connected.
     *
     * @return array{status: string, created: bool, transactionId: int|null, conversions: array<int, array{id: int, status: string}>, message: string}
     */
    public function duplicateOf(Transaction $transaction): array
    {
        return $this->result(
            self::STATUS_DUPLICATE,
            false,
            $transaction,
            'This sale was already recorded. Nothing new was created.'
        );
    }

    /**
     * Works out why a recorded sale earned no conversion, from the
     * engagements on its opportunity.
     *
     * An engagement is spent by the first conversion it earns. That is the
     * attribution rule, on WordPress and here: a referral pays for the sale
     * it led to, and a later purchase by the same visitor earns again only
     * when something gives the opportunity a fresh engagement first. A new
     * referral click does, a collaborator's coupon does, and so does a
     * program that binds the customer to the collaborator for repeat sales.
     *
     * @return array{0: string, 1: string} The reason code and the message.
     */
    protected function whyNothingWasAwarded(int $opportunityId): array
    {
        try {
            $engagements = $this->engagements->getEngagementsForOpportunity($opportunityId);
        } catch (RecordNotFoundException $e) {
            $engagements = [];
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);

            return [self::REASON_NOT_AWARDED, 'The sale was recorded. No program awarded a conversion for it.'];
        }

        $statuses = array_map(fn($engagement) => $engagement->getStatus(), $engagements);

        if ($statuses === []) {
            return [
                self::REASON_NO_ENGAGEMENT,
                'The sale was recorded. Nothing was awarded because no collaborator has an engagement with this visitor.',
            ];
        }

        if (in_array('active', $statuses, true)) {
            return [
                self::REASON_NOT_AWARDED,
                'The sale was recorded. A collaborator has an active engagement with this visitor, '
                . 'and no program awarded a conversion for this sale.',
            ];
        }

        if (in_array('complete', $statuses, true)) {
            return [
                self::REASON_ENGAGEMENT_USED,
                'The sale was recorded. Nothing was awarded because this visitor\'s referral already earned its conversion '
                . 'on an earlier sale. A repeat purchase earns again after a new referral visit or coupon, '
                . 'or under a program that pays on repeat sales.',
            ];
        }

        return [
            self::REASON_ENGAGEMENT_ENDED,
            'The sale was recorded. Nothing was awarded because the engagements with this visitor have expired or been cancelled.',
        ];
    }

    /**
     * Raises the sale and returns the transaction that was recorded for it
     * while its listeners ran, or null when none was.
     *
     * Reading the order's mapping afterwards cannot say who recorded it. When
     * two deliveries of one order run together both find the same transaction
     * there, and only one of them created it. TransactionCreated fires in the
     * request that did the creating, so listening for it for the length of
     * the broadcast is what tells the two apart.
     */
    protected function broadcastAndCaptureTransaction(SaleTriggered $sale): ?Transaction
    {
        $recorded = null;
        $capture = function (TransactionCreated $event) use (&$recorded): void {
            $recorded = $event->getTransaction();
        };

        $this->events->attach(TransactionCreated::class, $capture);

        try {
            $this->events->broadcast($sale);
        } finally {
            $this->events->detach(TransactionCreated::class, $capture);
        }

        return $recorded;
    }

    /**
     * Takes the order for this delivery. Returns false when another delivery
     * holds it.
     *
     * Inside a unit of work the insert waits while another delivery's claim
     * is still uncommitted. It then succeeds if that delivery was undone, and
     * is refused if it was saved. So by the time this answers false, the
     * other delivery's transaction can be read.
     *
     * A sale with no order id cannot be told apart from another, so there is
     * nothing to claim and it is let through.
     */
    protected function claimOrder(SaleTriggered $sale): bool
    {
        $bindingId = $sale->getBindingId();
        $bindingDataType = $sale->getBindingDataType();

        if ($bindingId === null || $bindingId === '' || $bindingDataType === null || $bindingDataType === '') {
            return true;
        }

        try {
            $this->mappings->createUnique([
                'localId' => $this->claimId($bindingId, $bindingDataType),
                'localType' => self::CLAIM_LOCAL_TYPE,
                'externalId' => $bindingId,
                'externalType' => $bindingDataType,
            ]);

            return true;
        } catch (DuplicateEntryException $e) {
            return false;
        }
    }

    /**
     * Reads the transaction of the delivery that holds the order's claim.
     *
     * Inside a database transaction the refused claim already waited for the
     * other delivery to finish, so its transaction is there on the first
     * read. Where each statement is saved on its own, the claim is refused at
     * once while the other delivery is still writing, so the read is tried
     * again for a short while.
     *
     * @return Transaction|null Null when the claim has no transaction behind it.
     */
    protected function awaitHolder(SaleTriggered $sale): ?Transaction
    {
        $attempts = $this->unitOfWork->isActive() ? 1 : static::HOLDER_READ_ATTEMPTS;

        for ($attempt = 1; $attempt <= $attempts; $attempt++) {
            $holder = $this->completion->findByBinding($sale->getBindingId(), $sale->getBindingDataType());

            if ($holder !== null) {
                return $holder;
            }

            if ($attempt < $attempts) {
                usleep(static::HOLDER_READ_INTERVAL_MICROSECONDS);
            }
        }

        return null;
    }

    /**
     * Gives the order's claim back.
     */
    protected function releaseClaim(SaleTriggered $sale): void
    {
        $bindingId = $sale->getBindingId();
        $bindingDataType = $sale->getBindingDataType();

        if ($bindingId === null || $bindingId === '' || $bindingDataType === null || $bindingDataType === '') {
            return;
        }

        $this->mappings->deleteMappingsForLocalId($this->claimId($bindingId, $bindingDataType), self::CLAIM_LOCAL_TYPE);
    }

    /**
     * The number a claim row is stored under. A claim maps no record, so the
     * local id is derived from the order, which lets one order's claim be
     * removed without touching another's.
     *
     * Two organizations with the same store and order number derive the same
     * number. That is fine: the mappings table keys every row by org first,
     * so each org holds its own claim.
     */
    protected function claimId(string $bindingId, string $bindingDataType): int
    {
        return (int) hexdec(substr(sha1($bindingDataType . '|' . $bindingId), 0, 12));
    }

    protected function opportunityExists(int $opportunityId): bool
    {
        if ($opportunityId <= 0) {
            return false;
        }

        try {
            $this->opportunities->find($opportunityId);

            return true;
        } catch (RecordNotFoundException $e) {
            return false;
        } catch (DatastoreErrorException $e) {
            // Unknown, not absent. Let the sale through rather than drop it.
            $this->logger->logException($e);

            return true;
        }
    }

    /**
     * @return Conversion[]
     */
    protected function conversionsFor(Transaction $transaction): array
    {
        try {
            $found = $this->conversions->andWhere([
                ['column' => 'transactionId', 'operator' => '=', 'value' => $transaction->getId()],
            ]);
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);

            return [];
        }

        $conversions = [];
        foreach ($found as $conversion) {
            if ($conversion instanceof Conversion) {
                $conversions[] = $conversion;
            }
        }

        return $conversions;
    }

    /**
     * @param Conversion[]|null $conversions Pass null to read them from the transaction.
     * @return array{status: string, created: bool, transactionId: int|null, conversions: array<int, array{id: int, status: string}>, message: string}
     */
    protected function result(string $status, bool $created, ?Transaction $transaction, string $message, ?array $conversions = null): array
    {
        if ($conversions === null) {
            $conversions = $transaction === null ? [] : $this->conversionsFor($transaction);
        }

        return [
            'status' => $status,
            'created' => $created,
            'transactionId' => $transaction?->getId(),
            'conversions' => array_map(
                fn(Conversion $conversion) => ['id' => $conversion->getId(), 'status' => $conversion->getStatus()],
                $conversions
            ),
            'message' => $message,
        ];
    }
}
