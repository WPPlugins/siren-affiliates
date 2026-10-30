<?php

namespace Siren\Inbound\Service\Services;

use DateTime;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\EventForwarding\Core\Services\ForwardedBinding;
use Siren\Inbound\Core\Datastores\InboundPendingAlias\Interfaces\InboundPendingAliasDatastore;
use Siren\Inbound\Core\Interfaces\CommerceMappingService;
use Siren\Inbound\Core\Models\InboundPendingAlias;

/**
 * Keeps an order's alias until the order is recorded, so no alias is lost.
 *
 * An alias event, such as Stripe's `invoice_payment.paid`, remembers an order
 * under one more id: the payment intent a later `charge.refunded` will carry.
 * Stripe does not promise to send events in order, so the alias can arrive
 * before the event that records the order. Before, that alias was ignored,
 * and a full refund of the order could never find it.
 *
 * Answering the alias with an error, so that Stripe sends it again, would not
 * do. Most invoices are never recorded, because nobody referred the customer,
 * so their aliases would fail on every try for three days. Stripe then emails
 * the merchant about a failing endpoint and can turn the endpoint off. So the
 * alias is acknowledged and kept here instead:
 *
 * - {@see hold()} keeps it when the order is not on record yet.
 * - {@see applyTo()} remembers the order under the alias the moment the
 *   order is recorded, and deletes the row. It runs on every recorded sale
 *   and renewal ({@see \Siren\Inbound\Service\Listeners\ApplyPendingOrderAliases}).
 * - {@see settle()} runs on the inbound sweep. An alias and its order can
 *   arrive at the same moment and each miss the other's row, so it applies
 *   recent aliases whose order is on record now. It also deletes aliases kept
 *   longer than {@see KEEP_DAYS} days, whose order is not coming.
 *
 * Every step is safe to repeat: an order is remembered under an id once.
 */
class PendingOrderAliasService
{
    /**
     * How long an alias waits for its order. Stripe keeps an event for 30
     * days, and an order is recorded by then or never.
     */
    public const KEEP_DAYS = 30;

    /** How far back the sweep looks for an alias that raced its order. */
    public const RECONCILE_MINUTES = 60;

    /** Rows read or deleted per query. */
    private const BATCH_SIZE = 100;

    public function __construct(
        protected InboundPendingAliasDatastore $aliases,
        protected CommerceMappingService $commerce,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * Keeps an alias for an order that is not on record yet.
     *
     * @param string $sourceSlug The inbound source slug.
     * @param string $orderType The type the order will be recorded under.
     * @param string $orderId The id the order will be recorded under.
     * @param string $aliasId The other id to remember the order under.
     */
    public function hold(string $sourceSlug, string $orderType, string $orderId, string $aliasId): void
    {
        try {
            if (!$this->isHeld($orderType, $orderId, $aliasId)) {
                $this->aliases->create([
                    'sourceSlug' => $sourceSlug,
                    'orderType' => $orderType,
                    'orderId' => $orderId,
                    'aliasId' => $aliasId,
                ]);
            }

            $this->forgetStale(self::BATCH_SIZE);
        } catch (DatastoreErrorException $e) {
            // The alias is lost, so a full refund of this order will not find
            // it. The delivery is still acknowledged: an error answer would
            // fail the same way on every retry.
            $this->logger->logException($e, 'An order alias could not be kept until its order is recorded.');
        }
    }

    /**
     * Remembers a just-recorded order under every alias kept for it.
     *
     * @param int $transactionId The order's transaction.
     * @param string $orderId The id the order was recorded under.
     * @param string $orderType The type it was recorded under.
     * @return int How many aliases were applied.
     */
    public function applyTo(int $transactionId, string $orderId, string $orderType): int
    {
        try {
            /** @var array<mixed> $rows */
            $rows = $this->aliases->where([[
                'type' => 'AND',
                'clauses' => [
                    ['column' => 'orderId', 'operator' => '=', 'value' => $orderId],
                ],
            ]], self::BATCH_SIZE);
        } catch (DatastoreErrorException $e) {
            // The sweep tries again within the hour.
            $this->logger->logException($e, 'The aliases kept for a recorded order could not be read.');

            return 0;
        }

        $applied = 0;

        foreach ($rows as $row) {
            if (!$row instanceof InboundPendingAlias || !in_array($orderType, ForwardedBinding::candidates($row->getOrderType()), true)) {
                continue;
            }

            if ($this->apply($row, $transactionId)) {
                $applied++;
            }
        }

        return $applied;
    }

    /**
     * Applies recent aliases whose order is on record now, and deletes
     * aliases whose order never came.
     *
     * @return int How many aliases were applied.
     */
    public function settle(): int
    {
        $since = (new DateTime())->modify('-' . self::RECONCILE_MINUTES . ' minutes')->format('Y-m-d H:i:s');
        $applied = 0;
        $afterId = 0;

        try {
            do {
                /** @var array<mixed> $rows */
                $rows = $this->aliases->where([[
                    'type' => 'AND',
                    'clauses' => [
                        ['column' => 'dateCreated', 'operator' => '>=', 'value' => $since],
                        ['column' => 'id', 'operator' => '>', 'value' => $afterId],
                    ],
                ]], self::BATCH_SIZE, null, 'id', 'ASC');

                foreach ($rows as $row) {
                    if (!$row instanceof InboundPendingAlias) {
                        continue;
                    }

                    $afterId = max($afterId, $row->getId());
                    $transaction = $this->commerce->findTransactionByExternalId($row->getOrderId(), $row->getOrderType());

                    if ($transaction !== null && $this->apply($row, $transaction->getId())) {
                        $applied++;
                    }
                }
            } while (count($rows) === self::BATCH_SIZE);

            $this->forgetStale(self::BATCH_SIZE * 10);
        } catch (DatastoreErrorException $e) {
            // The next sweep tries again.
            $this->logger->logException($e, 'Pending order aliases could not be settled.');
        }

        return $applied;
    }

    /**
     * Remembers the order under the alias, then deletes the row.
     */
    protected function apply(InboundPendingAlias $row, int $transactionId): bool
    {
        // Logs its own failures. Remembering an id twice is a no-op.
        $this->commerce->rememberTransactionAs($transactionId, $row->getAliasId(), $row->getOrderType());

        try {
            $this->aliases->delete($row->getId());
        } catch (DatastoreErrorException $e) {
            // The alias is applied. The row is deleted by a later apply,
            // which finds the alias already remembered, or by the sweep once
            // it is old.
            $this->logger->logException($e, 'An applied order alias could not be deleted.');
        }

        $this->logger->info('An order alias that arrived before its order was applied.', [
            'transactionId' => $transactionId,
            'orderId' => $row->getOrderId(),
            'aliasId' => $row->getAliasId(),
            'orderType' => $row->getOrderType(),
        ]);

        return true;
    }

    /**
     * @throws DatastoreErrorException
     */
    protected function isHeld(string $orderType, string $orderId, string $aliasId): bool
    {
        /** @var array<mixed> $rows */
        $rows = $this->aliases->where([[
            'type' => 'AND',
            'clauses' => [
                ['column' => 'orderId', 'operator' => '=', 'value' => $orderId],
                ['column' => 'orderType', 'operator' => '=', 'value' => $orderType],
                ['column' => 'aliasId', 'operator' => '=', 'value' => $aliasId],
            ],
        ]], 1);

        return $rows !== [];
    }

    /**
     * Deletes aliases kept longer than {@see KEEP_DAYS} days.
     *
     * @param int<1, max> $limit The most rows to delete.
     * @throws DatastoreErrorException
     */
    protected function forgetStale(int $limit): void
    {
        $cutoff = (new DateTime())->modify('-' . self::KEEP_DAYS . ' days')->format('Y-m-d H:i:s');

        /** @var array<mixed> $stale */
        $stale = $this->aliases->where([[
            'type' => 'AND',
            'clauses' => [
                ['column' => 'dateCreated', 'operator' => '<', 'value' => $cutoff],
            ],
        ]], $limit);

        foreach ($stale as $row) {
            if ($row instanceof InboundPendingAlias) {
                $this->aliases->delete($row->getId());
            }
        }
    }
}
