<?php

namespace Siren\Inbound\Service\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Inbound\Core\Datastores\InboundTestDelivery\Interfaces\InboundTestDeliveryDatastore;
use Siren\Inbound\Core\Interfaces\SupportsTestMode;
use Siren\Inbound\Core\Models\Adapters\InboundTestDeliveryAdapter;
use Siren\Inbound\Core\Models\InboundTestDelivery;
use Siren\Inbound\Core\Support\InboundPropertyContext;
use Siren\Inbound\Core\Models\InboundTestPreview;

/**
 * Keeps the log of deliveries received on a test-mode inbound connection.
 *
 * Each delivery gets one row: what it did, and who its tracking id credits.
 * The row is worked out from the payload before the delivery is recorded,
 * so "who would be credited" reads the referrals as they stood.
 *
 * The receiver then records the delivery for real, as a test
 * ({@see \Siren\Transactions\Core\Services\TestSaleContext}): a sale,
 * renewal or refund becomes a test transaction with its conversions and
 * held rewards, and a product or promotion code becomes a test store record.
 * The row names the test transaction it recorded, so the Test mode tab
 * links to it. When the live path recorded nothing, such as a repeat of an
 * order already recorded, the row says so.
 *
 * Renewals and refunds in the preview are matched against earlier test sales
 * in this table. The recording itself finds them through the test-mode
 * mappings, which never hold a live order or customer.
 *
 * Only the newest {@see self::KEEP} rows per source and Property are kept.
 *
 * @see \Siren\Inbound\Service\Rest\ReceiveInboundWebhook
 */
class InboundTestModeService
{
    public const KEEP = 50;

    protected InboundTestDeliveryDatastore $events;
    protected InboundTestAttributionResolver $attribution;
    protected LoggerStrategy $logger;
    protected InboundPropertyContext $context;

    public function __construct(
        InboundTestDeliveryDatastore      $events,
        InboundTestAttributionResolver $attribution,
        LoggerStrategy                 $logger,
        ?InboundPropertyContext        $context = null
    ) {
        // Without the shared context the log is not told apart by Property, as before Properties.
        $this->context = $context ?? new InboundPropertyContext();
        $this->events = $events;
        $this->attribution = $attribution;
        $this->logger = $logger;
    }

    /**
     * Previews a verified test delivery, records it, and logs the result.
     *
     * A redelivery of an event already logged returns the earlier row and
     * records nothing new.
     *
     * @param string $sourceSlug The inbound source slug.
     * @param SupportsTestMode $source The source that received the delivery.
     * @param Request $request The verified request.
     * @param (callable(): array{transactionId: int|null, outcome: string|null, note: string|null})|null $apply Records the delivery as a test once the preview is worked out, and says what it recorded. Without it nothing is recorded.
     * @return InboundTestDelivery
     * @throws DatastoreErrorException
     */
    public function record(string $sourceSlug, SupportsTestMode $source, Request $request, ?callable $apply = null): InboundTestDelivery
    {
        $preview = $source->previewTestEvent($request);

        $existing = $this->findByEventId($sourceSlug, $preview->getEventId());

        if ($existing !== null) {
            return $existing;
        }

        $outcome = $preview->getOutcome();
        $note = $preview->getNote();
        $opportunityId = $preview->getOpportunityId();
        $externalId = $preview->getExternalId();
        $credits = [];

        if ($outcome === InboundTestPreview::OUTCOME_RENEWAL) {
            $firstSale = $preview->getCustomerId() === null
                ? null
                : $this->findEarlierSale(['customerId' => $preview->getCustomerId()], $sourceSlug);

            if ($firstSale === null) {
                $outcome = InboundTestDelivery::OUTCOME_IGNORED;
                $note = 'No earlier test sale for this customer, so the renewal would not be attributed.';
            } else {
                $opportunityId = $firstSale->getOpportunityId();
            }
        }

        if ($outcome === InboundTestPreview::OUTCOME_REFUND) {
            $sale = $this->findSaleForRefund($sourceSlug, $preview->getRefundCandidates());

            if ($sale === null) {
                $outcome = InboundTestDelivery::OUTCOME_IGNORED;
                $note = 'No earlier test sale matches this refund.';
            } else {
                $externalId = $sale->getExternalId();
                $opportunityId = $sale->getOpportunityId();
                $credits = $sale->getCredits();
                $note = 'Would reverse the commission on the test sale for ' . $externalId . '.';
            }
        }

        if (in_array($outcome, [InboundTestPreview::OUTCOME_SALE, InboundTestPreview::OUTCOME_RENEWAL], true)
            && $opportunityId !== null
        ) {
            if (!$this->attribution->opportunityExists($opportunityId)) {
                $note = 'Tracking id ' . $opportunityId . ' does not match a visit in Siren, so no one would be credited.';
            } else {
                $credits = $this->attribution->creditsFor($opportunityId);

                if ($credits === []) {
                    $note = 'Tracking id ' . $opportunityId . ' has no active referral, so no one would be credited.';
                }
            }
        }

        $transactionId = null;

        if ($apply !== null) {
            [$outcome, $note, $transactionId] = $this->applied($outcome, $note, $apply());
        }

        return $this->store(new InboundTestDelivery(
            0,
            $sourceSlug,
            $outcome,
            $preview->getEventId(),
            $preview->getEventType(),
            $note,
            $preview->getAmount(),
            $preview->getCurrency(),
            $externalId,
            $preview->getCustomerId(),
            $opportunityId,
            $credits,
            null,
            $transactionId
        ));
    }

    /**
     * The row's outcome and note once the delivery was recorded.
     *
     * A recorded sale, renewal or refund keeps the outcome the recording
     * names. A sale, renewal or refund that recorded nothing becomes ignored,
     * with the reason the live path gave. A product or promotion code keeps
     * its preview.
     *
     * @param array{transactionId: int|null, outcome: string|null, note: string|null} $recorded
     * @return array{0: string, 1: string|null, 2: int|null}
     */
    protected function applied(string $outcome, ?string $note, array $recorded): array
    {
        $transactionId = $recorded['transactionId'];

        if ($transactionId !== null) {
            $recordedOutcome = $recorded['outcome'] ?? $outcome;

            return [
                $recordedOutcome,
                // A recorded transaction takes the recorded note. The preview's note applies only while the outcome is the preview's.
                $recorded['note'] ?? ($outcome === $recordedOutcome ? $note : null),
                $transactionId,
            ];
        }

        if (in_array($outcome, [InboundTestPreview::OUTCOME_SALE, InboundTestPreview::OUTCOME_RENEWAL, InboundTestPreview::OUTCOME_REFUND], true)) {
            return [InboundTestDelivery::OUTCOME_IGNORED, $recorded['note'] ?? $note, null];
        }

        return [$outcome, $recorded['note'] ?? $note, null];
    }

    /**
     * Unlinks the rows that name test transactions deleted since, so the
     * Test mode tab no longer links to them. The rows stay, and still say
     * they recorded one: the link becomes 0.
     *
     * @param list<int> $transactionIds
     * @throws DatastoreErrorException
     */
    public function forgetTransactions(array $transactionIds): void
    {
        if ($transactionIds === []) {
            return;
        }

        $rows = $this->deliveriesOnly($this->events->where([[
            'type' => 'AND',
            'clauses' => [
                ['column' => 'transactionId', 'operator' => 'IN', 'value' => array_values(array_unique($transactionIds))],
            ],
        ]], 1000));

        foreach ($rows as $row) {
            $this->events->update($row->getId(), ['transactionId' => 0]);
        }
    }

    /**
     * Records a delivery refused because it arrived in the wrong mode.
     *
     * Only the event's identity and amount are kept, so the merchant can see
     * which delivery reached the wrong endpoint. Nothing about it is credited.
     *
     * @param string $sourceSlug The inbound source slug.
     * @param SupportsTestMode $source The source that received the delivery.
     * @param Request $request The verified request.
     * @param string $note Why it was refused.
     * @return void
     */
    public function recordRefused(string $sourceSlug, SupportsTestMode $source, Request $request, string $note): void
    {
        $preview = $source->previewTestEvent($request);

        try {
            $this->store(new InboundTestDelivery(
                0,
                $sourceSlug,
                InboundTestDelivery::OUTCOME_REFUSED,
                $preview->getEventId(),
                $preview->getEventType(),
                $note,
                $preview->getAmount(),
                $preview->getCurrency()
            ));
        } catch (DatastoreErrorException $e) {
            // The refusal itself must still stand when the log cannot be written.
            $this->logger->logException($e);
        }
    }

    /**
     * Lists the newest test events for a source, newest first.
     *
     * @param string $sourceSlug The inbound source slug.
     * @param positive-int $limit The most rows to return.
     * @return list<InboundTestDelivery>
     * @throws DatastoreErrorException
     */
    public function recent(string $sourceSlug, int $limit = self::KEEP): array
    {
        return $this->deliveriesOnly($this->events->where(
            $this->conditions($sourceSlug),
            $limit,
            null,
            'id',
            'DESC'
        ));
    }

    /**
     * Deletes every test event for a source.
     *
     * @param string $sourceSlug The inbound source slug.
     * @return void
     * @throws DatastoreErrorException
     */
    public function clear(string $sourceSlug): void
    {
        foreach ($this->recent($sourceSlug, 1000) as $event) {
            $this->events->delete($event->getId());
        }
    }

    /**
     * Writes a test event and trims the source's log to the newest rows.
     *
     * @param InboundTestDelivery $event The event to write (its id is ignored).
     * @return InboundTestDelivery The stored event.
     * @throws DatastoreErrorException
     */
    protected function store(InboundTestDelivery $event): InboundTestDelivery
    {
        /** @var InboundTestDelivery $stored */
        $stored = $this->events->create([
            'sourceSlug' => $event->getSourceSlug(),
            'outcome' => $event->getOutcome(),
            'eventId' => $event->getEventId(),
            'eventType' => $event->getEventType(),
            'note' => $event->getNote(),
            'amount' => $event->getAmount(),
            'currency' => $event->getCurrency(),
            'externalId' => $event->getExternalId(),
            'customerId' => $event->getCustomerId(),
            'opportunityId' => $event->getOpportunityId(),
            'credits' => InboundTestDeliveryAdapter::encodeCredits($event->getCredits()),
            'propertyId' => $this->context->propertyId(),
        ] + ($event->getTransactionId() === null ? [] : ['transactionId' => $event->getTransactionId()]));

        $this->trim($event->getSourceSlug());

        return $stored;
    }

    /**
     * Deletes all but the newest {@see self::KEEP} rows for a source.
     *
     * @param string $sourceSlug The inbound source slug.
     * @return void
     */
    protected function trim(string $sourceSlug): void
    {
        try {
            $stale = $this->deliveriesOnly($this->events->where(
                $this->conditions($sourceSlug),
                100,
                self::KEEP,
                'id',
                'DESC'
            ));

            foreach ($stale as $event) {
                $this->events->delete($event->getId());
            }
        } catch (DatastoreErrorException $e) {
            // An untrimmed log is harmless. The next delivery trims it.
            $this->logger->logException($e);
        }
    }

    /**
     * Builds one AND group scoped to a source, plus any further clauses.
     *
     * @param string $sourceSlug The inbound source slug.
     * @param array{column: string, operator: string, value: mixed} ...$clauses
     * @return list<array{type: string, clauses: list<array{column: string, operator: string, value: mixed}>}>
     */
    protected function conditions(string $sourceSlug, array ...$clauses): array
    {
        $propertyId = $this->context->propertyId();

        return [[
            'type' => 'AND',
            'clauses' => array_values([
                ['column' => 'sourceSlug', 'operator' => '=', 'value' => $sourceSlug],
                // Each Property keeps its own log, so one store's test purchases never show on another's.
                ...($propertyId === null ? [] : [['column' => 'propertyId', 'operator' => '=', 'value' => $propertyId]]),
                ...$clauses,
            ]),
        ]];
    }

    /**
     * Keeps only test-delivery models from a datastore result.
     *
     * @param array<mixed> $rows
     * @return list<InboundTestDelivery>
     */
    protected function deliveriesOnly(array $rows): array
    {
        return array_values(array_filter($rows, fn($row) => $row instanceof InboundTestDelivery));
    }

    /**
     * @param string $sourceSlug The inbound source slug.
     * @param string|null $eventId The platform's event id.
     * @return InboundTestDelivery|null An earlier row for the same event, not counting refusals.
     * @throws DatastoreErrorException
     */
    protected function findByEventId(string $sourceSlug, ?string $eventId): ?InboundTestDelivery
    {
        if ($eventId === null) {
            return null;
        }

        $rows = $this->deliveriesOnly($this->events->where($this->conditions(
            $sourceSlug,
            ['column' => 'eventId', 'operator' => '=', 'value' => $eventId],
            ['column' => 'outcome', 'operator' => '!=', 'value' => InboundTestDelivery::OUTCOME_REFUSED]
        ), 1));

        return $rows[0] ?? null;
    }

    /**
     * Finds the newest earlier test sale matching a column.
     *
     * @param array<string, string> $match One column name and the value it must hold.
     * @param string $sourceSlug The inbound source slug.
     * @return InboundTestDelivery|null
     * @throws DatastoreErrorException
     */
    protected function findEarlierSale(array $match, string $sourceSlug): ?InboundTestDelivery
    {
        $clauses = [
            ['column' => 'outcome', 'operator' => 'IN', 'value' => [InboundTestDelivery::OUTCOME_SALE, InboundTestDelivery::OUTCOME_RENEWAL]],
        ];

        foreach ($match as $column => $value) {
            $clauses[] = ['column' => $column, 'operator' => '=', 'value' => $value];
        }

        $rows = $this->deliveriesOnly($this->events->where($this->conditions($sourceSlug, ...$clauses), 1, null, 'id', 'DESC'));

        return $rows[0] ?? null;
    }

    /**
     * Finds the earlier test sale a refund points at, by order id candidate.
     *
     * @param string $sourceSlug The inbound source slug.
     * @param list<string> $candidates Order ids, in the order the live path tries them.
     * @return InboundTestDelivery|null
     * @throws DatastoreErrorException
     */
    protected function findSaleForRefund(string $sourceSlug, array $candidates): ?InboundTestDelivery
    {
        foreach ($candidates as $candidate) {
            $sale = $this->findEarlierSale(['externalId' => $candidate], $sourceSlug);

            if ($sale !== null) {
                return $sale;
            }
        }

        return null;
    }
}
