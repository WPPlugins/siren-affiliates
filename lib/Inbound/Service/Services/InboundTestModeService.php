<?php

namespace Siren\Inbound\Service\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Inbound\Core\Datastores\InboundTestDelivery\Interfaces\InboundTestDeliveryDatastore;
use Siren\Inbound\Core\Interfaces\SupportsTestMode;
use Siren\Inbound\Core\Models\Adapters\InboundTestDeliveryAdapter;
use Siren\Inbound\Core\Models\InboundTestDelivery;
use Siren\Inbound\Core\Models\InboundTestPreview;

/**
 * Records deliveries received on a test-mode inbound connection.
 *
 * A test delivery is a dry run. Its whole footprint is one row in the test
 * events table: what the delivery would have done on a live connection, and
 * who its tracking id would have credited. It never raises a domain event,
 * so it creates no transaction, conversion, obligation, payout, balance,
 * report row, usage count, or collaborator email. It also writes no order or
 * customer mapping, so it cannot make a later live delivery look like a
 * duplicate or attribute a live renewal.
 *
 * Renewals and refunds are matched against earlier test sales in the same
 * table, since a test customer or test order never exists in live data.
 *
 * Only the newest {@see self::KEEP} rows per source are kept.
 *
 * @see \Siren\Inbound\Service\Rest\ReceiveInboundWebhook
 */
class InboundTestModeService
{
    public const KEEP = 50;

    protected InboundTestDeliveryDatastore $events;
    protected InboundTestAttributionResolver $attribution;
    protected LoggerStrategy $logger;

    public function __construct(
        InboundTestDeliveryDatastore      $events,
        InboundTestAttributionResolver $attribution,
        LoggerStrategy                 $logger
    ) {
        $this->events = $events;
        $this->attribution = $attribution;
        $this->logger = $logger;
    }

    /**
     * Previews a verified test delivery and records the result.
     *
     * A redelivery of an event already recorded returns the earlier row and
     * records nothing new.
     *
     * @param string $sourceSlug The inbound source slug.
     * @param SupportsTestMode $source The source that received the delivery.
     * @param Request $request The verified request.
     * @return InboundTestDelivery
     * @throws DatastoreErrorException
     */
    public function record(string $sourceSlug, SupportsTestMode $source, Request $request): InboundTestDelivery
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
            $credits
        ));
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
        ]);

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
     * @return list<array{clauses: list<array{column: string, operator: string, value: mixed}>}>
     */
    protected function conditions(string $sourceSlug, array ...$clauses): array
    {
        return [[
            'clauses' => array_values([
                ['column' => 'sourceSlug', 'operator' => '=', 'value' => $sourceSlug],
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
