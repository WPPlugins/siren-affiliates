<?php

namespace Siren\WordPress\Extensions\NorthCommerce\Services;

use North_Commerce_Db_Agent;

/**
 * Reads North Commerce's own tables through its entity access.
 *
 * North Commerce filters what entity access returns by who is asking. A
 * renewal is charged by a scheduled action with nobody signed in, so these
 * reads run as an administrator, the way North Commerce's own renewal code
 * reads them. They only read.
 */
class NorthCommerceRecords
{
    /**
     * The line items of an order, as stored.
     *
     * @return array<int, array<string, mixed>>
     */
    public function lineItemsOf(string $orderId): array
    {
        return $this->read(fn($entities) => $entities->list('line_items', ['order_id' => $orderId]));
    }

    /**
     * The orders a subscription or payment plan (a `scheduled_charges` row)
     * charged: the order it started with and each renewal order after it.
     *
     * @return array<string, array<string, mixed>> Orders keyed by id.
     */
    public function ordersOfScheduledCharge(string $scheduledChargeId): array
    {
        $lineItems = $this->read(fn($entities) => $entities->list(
            'line_items',
            ['scheduled_charge_id' => $scheduledChargeId],
            ['expand' => 'order']
        ));

        $orders = [];

        foreach ($lineItems as $lineItem) {
            $order = $lineItem['order'] ?? null;

            if (is_array($order) && isset($order['id'])) {
                $orders[(string) $order['id']] = $order;
            }
        }

        return $orders;
    }

    /**
     * @param callable(\North_Commerce_Db_Entity_Access): mixed $read
     * @return array<int, array<string, mixed>>
     */
    protected function read(callable $read): array
    {
        if (!class_exists(North_Commerce_Db_Agent::class)) {
            return [];
        }

        // North Commerce offers its data layer only as this singleton.
        $agent = North_Commerce_Db_Agent::instance();
        $entities = $agent->entityAccess();
        $rows = $agent->perspectiveManager()->asAdministrator(fn() => $read($entities));

        return is_array($rows) ? $rows : [];
    }
}
