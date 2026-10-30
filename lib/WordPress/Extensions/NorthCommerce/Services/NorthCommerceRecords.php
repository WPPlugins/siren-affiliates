<?php

namespace Siren\WordPress\Extensions\NorthCommerce\Services;

use North_Commerce_Db_Agent;

/**
 * Reads North Commerce's own tables through its entity access.
 *
 * North Commerce filters what entity access returns by who is asking. A
 * renewal is charged by a scheduled action with nobody signed in, so these
 * reads run as an administrator, the way North Commerce's own renewal code
 * reads them. A forwarded sale's coupon codes are read the same way, since
 * the shopper who placed the order may not see the coupon. They only read.
 */
class NorthCommerceRecords
{
    /** The slug of North Commerce's trash status. */
    public const TRASHED = 'trashed';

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
     * The coupon codes an order used: each `coupon_orders` row's coupon, by
     * its name, which is the code shoppers type.
     *
     * @return string[]
     */
    public function couponCodesOf(string $orderId): array
    {
        $codes = [];

        foreach ($this->read(fn($entities) => $entities->list('coupon_orders', ['order_id' => $orderId])) as $link) {
            $couponId = $link['coupon_id'] ?? null;

            if ($couponId === null || $couponId === '') {
                continue;
            }

            foreach ($this->read(fn($entities) => [$entities->get('coupons', ['id' => $couponId])]) as $coupon) {
                $name = $coupon['name'] ?? null;

                if (is_string($name) && $name !== '') {
                    $codes[] = $name;
                }
            }
        }

        return $codes;
    }

    /**
     * How many products the store lists: every product it has not deleted
     * or moved to the trash.
     */
    public function productCount(): int
    {
        $count = $this->readValue(fn($entities) => $entities->count('products', $this->listedProducts()));

        return is_numeric($count) ? max(0, (int) $count) : 0;
    }

    /**
     * One page of the products the store lists, by id, with each one's
     * status and type.
     *
     * @return array<int, array<string, mixed>>
     */
    public function productPage(int $offset, int $limit): array
    {
        return $this->read(fn($entities) => $entities->list('products', $this->listedProducts(), [
            'limit' => max(1, $limit),
            'offset' => max(0, $offset),
            'order_by' => 'products.id',
            'expand' => ['product_status', 'product_type'],
        ]));
    }

    /**
     * One product with its status and type, whatever its status, or null
     * when the store has no such product or deleted it.
     *
     * @return array<string, mixed>|null
     */
    public function product(int $productId): ?array
    {
        if ($productId <= 0) {
            return null;
        }

        $rows = $this->read(fn($entities) => $entities->list('products', ['id' => $productId, 'deleted' => null], [
            'limit' => 1,
            'expand' => ['product_status', 'product_type'],
        ]));

        return $rows[0] ?? null;
    }

    /**
     * The products a list holds: not deleted, and not in the trash.
     *
     * @return array<string, mixed>
     */
    protected function listedProducts(): array
    {
        return ['deleted' => null, 'product_status.slug' => ['<>', self::TRASHED]];
    }

    /**
     * @param callable(\North_Commerce_Db_Entity_Access): mixed $read
     * @return array<int, array<string, mixed>>
     */
    protected function read(callable $read): array
    {
        $rows = $this->readValue($read);

        return is_array($rows) ? $rows : [];
    }

    /**
     * @param callable(\North_Commerce_Db_Entity_Access): mixed $read
     * @return mixed
     */
    protected function readValue(callable $read)
    {
        if (!class_exists(North_Commerce_Db_Agent::class)) {
            return null;
        }

        // North Commerce offers its data layer only as this singleton.
        $agent = North_Commerce_Db_Agent::instance();
        $entities = $agent->entityAccess();

        return $agent->perspectiveManager()->asAdministrator(fn() => $read($entities));
    }
}
