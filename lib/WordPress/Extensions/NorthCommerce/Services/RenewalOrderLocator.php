<?php

namespace Siren\WordPress\Extensions\NorthCommerce\Services;

/**
 * Tells a North Commerce renewal order from a first purchase.
 *
 * North Commerce runs subscriptions and payment plans as scheduled charges.
 * After the first purchase is paid, it links the purchase's line item to a
 * new `scheduled_charges` row. Each renewal is a new order, created with its
 * line item already linked to that row. So the orders linked to a scheduled
 * charge are the purchase it started with and its renewals, and the oldest
 * of them is the purchase. Orders are numbered as they are created.
 */
class RenewalOrderLocator
{
    public function __construct(protected NorthCommerceRecords $records)
    {
    }

    /**
     * The order a renewal order renews, or null when the order renews nothing,
     * such as a first purchase or an order of one-time products.
     */
    public function originalOrderOf(string $orderId): ?string
    {
        foreach ($this->records->lineItemsOf($orderId) as $lineItem) {
            $scheduledChargeId = $lineItem['scheduled_charge_id'] ?? null;

            if (!is_string($scheduledChargeId) || $scheduledChargeId === '') {
                continue;
            }

            $first = $this->oldest($this->records->ordersOfScheduledCharge($scheduledChargeId));

            if ($first !== null && $first !== $orderId) {
                return $first;
            }
        }

        return null;
    }

    public function isRenewal(string $orderId): bool
    {
        return $this->originalOrderOf($orderId) !== null;
    }

    /**
     * The id of the order created first, by its order number.
     *
     * @param array<string, array<string, mixed>> $orders
     */
    protected function oldest(array $orders): ?string
    {
        $oldest = null;

        foreach ($orders as $id => $order) {
            $number = (int) ($order['order_number'] ?? PHP_INT_MAX);

            if ($oldest === null || $number < $oldest[1] || ($number === $oldest[1] && strcmp((string) $id, $oldest[0]) < 0)) {
                $oldest = [(string) $id, $number];
            }
        }

        return $oldest[0] ?? null;
    }
}
