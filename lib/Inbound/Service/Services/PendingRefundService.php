<?php

namespace Siren\Inbound\Service\Services;

use DateTime;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Inbound\Core\Datastores\InboundPendingRefund\Interfaces\InboundPendingRefundDatastore;
use Siren\Inbound\Core\Interfaces\CommerceMappingService;
use Siren\Inbound\Core\Interfaces\ReplaysEarlyRefunds;
use Siren\Inbound\Core\Models\InboundPendingRefund;
use Siren\Inbound\Core\Models\OutcomeMapping;
use Siren\Mappings\Core\Datastores\Mapping\Interfaces\MappingDatastore;
use Siren\EventForwarding\Core\Services\ForwardedBinding;
use Siren\Mappings\Core\Models\Mapping;
use Siren\Transactions\Core\Services\TestSaleContext;

/**
 * Keeps a refund until its order is recorded, so no refund is lost.
 *
 * A Stripe `charge.refunded` or a Shopify `refunds/create` can arrive before
 * the event that records its order, since platforms do not send events in
 * order. Before, such a refund was ignored, and when the order was recorded
 * later its commission stood although the sale was refunded. Answering with
 * an error so the platform sends the refund again would not do: most refunds
 * are of orders Siren never records, such as a charge nobody referred, so they
 * would fail on every try. So the refund is acknowledged and kept here, the
 * same way {@see PendingOrderAliasService} keeps an alias:
 *
 * - {@see hold()} keeps it, cut down to what the refund mapping reads
 *   ({@see RefundPayloadKeeper}), one row per id the order may be recorded
 *   under. A redelivery of the same refund is kept once.
 * - {@see replayFor()} decides the kept refunds of an order the moment its
 *   sale is complete, after its conversions and rewards exist and auto-approve
 *   has run, by handing them back to the source that kept them. A whole
 *   refund then reverses the commission, and a partial one notes the sale,
 *   exactly as a live delivery would. The rows are deleted. It runs on every
 *   inbound sale and renewal ({@see \Siren\Inbound\Service\Listeners\ReplayPendingRefunds}).
 * - {@see settle()} runs on the inbound sweep. A refund and its order can
 *   arrive at the same moment and each miss the other, so it replays recent
 *   refunds whose order is on record now. It also deletes refunds kept longer
 *   than {@see KEEP_DAYS} days, whose order is not coming.
 *
 * A refund kept from a test-mode delivery names a test order type, such as
 * `stripe_test_order@property:7`. It is replayed only for the test order of
 * that type, and always as a test ({@see TestSaleContext}), so the sweep
 * outside the test delivery still marks and holds what it changes. A live
 * order with the same id never replays it.
 *
 * Every query names its clause type, and every step is safe to repeat: a
 * kept refund is replayed once, then its rows are gone.
 */
class PendingRefundService
{
    /**
     * How long a refund waits for its order. Stripe keeps an event for 30
     * days, and an order is recorded by then or never.
     */
    public const KEEP_DAYS = 30;

    /** How far back the sweep looks for a refund that raced its order. */
    public const RECONCILE_MINUTES = 60;

    /** Rows read or deleted per query. */
    private const BATCH_SIZE = 100;

    public function __construct(
        protected InboundPendingRefundDatastore $refunds,
        protected CommerceMappingService $commerce,
        protected MappingDatastore $mappings,
        protected InboundSourceProviderService $sources,
        protected RefundPayloadKeeper $keeper,
        protected EventStrategy $events,
        protected LoggerStrategy $logger,
        protected ?TestSaleContext $testSales = null
    ) {
    }

    /**
     * Keeps a refund of an order that is not on record yet.
     *
     * @param string $sourceSlug The inbound source slug.
     * @param string $eventType The refund's event type.
     * @param string $orderType The type the order will be recorded under.
     * @param list<string> $orderIds Each id the order may be recorded under.
     * @param OutcomeMapping $mapping The refund mapping, which says what to keep.
     * @param array<mixed> $data The refund's body.
     */
    public function hold(string $sourceSlug, string $eventType, string $orderType, array $orderIds, OutcomeMapping $mapping, array $data): void
    {
        $payload = $this->keeper->keep($mapping, $data);
        $key = sha1((string) json_encode([$sourceSlug, $eventType, $orderType, $payload]));

        try {
            if ($this->rowsOf($key) === []) {
                foreach (array_unique($orderIds) as $orderId) {
                    $this->refunds->create([
                        'sourceSlug' => $sourceSlug,
                        'eventType' => $eventType,
                        'orderType' => $orderType,
                        'orderId' => $orderId,
                        'refundKey' => $key,
                        'payload' => json_encode($payload),
                    ]);
                }
            }

            $this->forgetStale(self::BATCH_SIZE);
        } catch (DatastoreErrorException $e) {
            // The refund is lost, so its commission stands if the order is
            // recorded later. The delivery is still acknowledged: an error
            // answer would fail the same way on every retry.
            $this->logger->logException($e, 'A refund could not be kept until its order is recorded.');
        }
    }

    /**
     * Decides the refunds kept for a just-completed sale.
     *
     * @return int How many refunds were replayed.
     */
    public function replayFor(int $transactionId): int
    {
        try {
            /** @var array<mixed> $mappings */
            $mappings = $this->mappings->where([[
                'type' => 'AND',
                'clauses' => [
                    ['column' => 'localId', 'operator' => '=', 'value' => $transactionId],
                    ['column' => 'localType', 'operator' => '=', 'value' => 'transaction'],
                ],
            ]], self::BATCH_SIZE);

            /** @var array<string, list<string>> $orderIds The types the sale is recorded under, by order id. */
            $orderIds = [];

            foreach ($mappings as $mapping) {
                if ($mapping instanceof Mapping) {
                    $orderIds[(string) $mapping->getExternalId()][] = (string) $mapping->getExternalType();
                }
            }

            if ($orderIds === []) {
                return 0;
            }

            /** @var array<mixed> $rows */
            $rows = $this->refunds->where([[
                'type' => 'AND',
                'clauses' => [
                    ['column' => 'orderId', 'operator' => 'IN', 'value' => array_keys($orderIds)],
                ],
            ]], self::BATCH_SIZE, null, 'id', 'ASC');
        } catch (DatastoreErrorException $e) {
            // The sweep tries again within the hour.
            $this->logger->logException($e, 'The refunds kept for a completed sale could not be read.');

            return 0;
        }

        // Only a refund kept for this order's own type, so a live order never
        // replays a test refund of the same id, or a test order a live one.
        $rows = array_values(array_filter($rows, function ($row) use ($orderIds): bool {
            if (!$row instanceof InboundPendingRefund) {
                return false;
            }

            foreach ($orderIds[$row->getOrderId()] ?? [] as $type) {
                if (in_array($row->getOrderType(), ForwardedBinding::candidates($type), true)
                    || in_array($type, ForwardedBinding::candidates($row->getOrderType()), true)) {
                    return true;
                }
            }

            return false;
        }));

        return $this->replayRows($rows);
    }

    /**
     * Replays recent refunds whose order is on record now, and deletes
     * refunds whose order never came.
     *
     * @return int How many refunds were replayed.
     */
    public function settle(): int
    {
        $since = (new DateTime())->modify('-' . self::RECONCILE_MINUTES . ' minutes')->format('Y-m-d H:i:s');
        $replayed = 0;
        $afterId = 0;

        try {
            do {
                /** @var array<mixed> $rows */
                $rows = $this->refunds->where([[
                    'type' => 'AND',
                    'clauses' => [
                        ['column' => 'dateCreated', 'operator' => '>=', 'value' => $since],
                        ['column' => 'id', 'operator' => '>', 'value' => $afterId],
                    ],
                ]], self::BATCH_SIZE, null, 'id', 'ASC');

                $onRecord = [];

                foreach ($rows as $row) {
                    if (!$row instanceof InboundPendingRefund) {
                        continue;
                    }

                    $afterId = max($afterId, $row->getId());

                    if ($this->commerce->findTransactionByExternalId($row->getOrderId(), $row->getOrderType()) !== null) {
                        $onRecord[] = $row;
                    }
                }

                $replayed += $this->replayRows($onRecord);
            } while (count($rows) === self::BATCH_SIZE);

            $this->forgetStale(self::BATCH_SIZE * 10);
        } catch (DatastoreErrorException $e) {
            // The next sweep tries again.
            $this->logger->logException($e, 'Kept refunds could not be settled.');
        }

        return $replayed;
    }

    /**
     * Replays each refund the rows belong to once, oldest first.
     *
     * @param array<mixed> $rows
     * @return int How many refunds were replayed.
     */
    protected function replayRows(array $rows): int
    {
        /** @var array<string, InboundPendingRefund> $byKey The first row of each refund. */
        $byKey = [];

        foreach ($rows as $row) {
            if ($row instanceof InboundPendingRefund && !isset($byKey[$row->getRefundKey()])) {
                $byKey[$row->getRefundKey()] = $row;
            }
        }

        $replayed = 0;

        foreach ($byKey as $key => $row) {
            if ($this->replay($key, $row)) {
                $replayed++;
            }
        }

        return $replayed;
    }

    /**
     * Hands a kept refund back to its source, raises what it decided, and
     * deletes its rows.
     */
    protected function replay(string $key, InboundPendingRefund $row): bool
    {
        $source = $this->sources->get($row->getSourceSlug());

        if (!$source instanceof ReplaysEarlyRefunds) {
            $this->logger->error('A kept refund could not be replayed: its source is not connected or cannot replay refunds.', [
                'sourceSlug' => $row->getSourceSlug(),
                'orderId' => $row->getOrderId(),
            ]);

            return false;
        }

        // A refund kept from a test delivery is replayed as a test, also on the sweep.
        if ($this->testSales !== null && InboundBindingTypes::isTestType($row->getOrderType(), $row->getSourceSlug())) {
            return $this->testSales->run(fn(): bool => $this->replayKept($key, $row, $source));
        }

        return $this->replayKept($key, $row, $source);
    }

    /**
     * Replays one kept refund through its source, then deletes its rows.
     */
    protected function replayKept(string $key, InboundPendingRefund $row, ReplaysEarlyRefunds $source): bool
    {
        $result = $source->replayRefund($row->getEventType(), $row->getPayload(), $row->getOrderType());

        if ($result->getEvents() === []) {
            // The order is still not on record under this refund's ids. The
            // refund stays kept for a later sale or the sweep.
            return false;
        }

        // Deleted first, so a listener that completes another sale of the
        // same order cannot replay the refund twice.
        try {
            foreach ($this->rowsOf($key) as $kept) {
                $this->refunds->delete($kept->getId());
            }
        } catch (DatastoreErrorException $e) {
            // Replaying without deleting could reverse twice. A later replay
            // or the sweep tries again.
            $this->logger->logException($e, 'A kept refund could not be cleared before it was replayed.');

            return false;
        }

        foreach ($result->getEvents() as $event) {
            $this->events->broadcast($event);
        }

        $this->logger->info('A refund that arrived before its order was replayed.', [
            'orderId' => $row->getOrderId(),
            'orderType' => $row->getOrderType(),
            'eventType' => $row->getEventType(),
        ]);

        return true;
    }

    /**
     * @return list<InboundPendingRefund>
     * @throws DatastoreErrorException
     */
    protected function rowsOf(string $key): array
    {
        /** @var array<mixed> $rows */
        $rows = $this->refunds->where([[
            'type' => 'AND',
            'clauses' => [
                ['column' => 'refundKey', 'operator' => '=', 'value' => $key],
            ],
        ]], self::BATCH_SIZE);

        return array_values(array_filter($rows, fn($row): bool => $row instanceof InboundPendingRefund));
    }

    /**
     * Deletes refunds kept longer than {@see KEEP_DAYS} days.
     *
     * @param int<1, max> $limit The most rows to delete.
     * @throws DatastoreErrorException
     */
    protected function forgetStale(int $limit): void
    {
        $cutoff = (new DateTime())->modify('-' . self::KEEP_DAYS . ' days')->format('Y-m-d H:i:s');

        /** @var array<mixed> $stale */
        $stale = $this->refunds->where([[
            'type' => 'AND',
            'clauses' => [
                ['column' => 'dateCreated', 'operator' => '<', 'value' => $cutoff],
            ],
        ]], $limit);

        foreach ($stale as $row) {
            if ($row instanceof InboundPendingRefund) {
                $this->refunds->delete($row->getId());
            }
        }
    }
}
