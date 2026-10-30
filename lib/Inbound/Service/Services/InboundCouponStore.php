<?php

namespace Siren\Inbound\Service\Services;

/**
 * Which of Siren Cloud's own stores the coupon codes being looked up belong to.
 *
 * Cloud takes in orders from Stripe and Shopify, and each store owns its own
 * coupon codes. While Cloud records an order, raises its coupon uses, or
 * settles a held one, it runs that work inside {@see self::runFor()} with the
 * order's store. The coupon lookup then finds only that store's alias, or an
 * alias Cloud created for every store, and never another store's
 * ({@see \Siren\SaaS\EventForwarding\StoreCouponAliasScope}).
 *
 * Resolve this class from the container, so the code that records an order
 * and the coupon lookup share one instance.
 */
final class InboundCouponStore
{
    /** @var list<string> The stores of the runs in progress, innermost last. */
    private array $stores = [];

    /**
     * Runs the work with coupon lookups kept to the store, and returns what it returns.
     *
     * @template T
     * @param string $store The inbound source slug, such as `shopify`.
     * @param callable(): T $work
     * @return T
     */
    public function runFor(string $store, callable $work): mixed
    {
        $this->stores[] = strtolower(trim($store));

        try {
            return $work();
        } finally {
            array_pop($this->stores);
        }
    }

    /**
     * The store coupon lookups are kept to right now, or null outside a run.
     */
    public function current(): ?string
    {
        $store = end($this->stores);

        return $store === false ? null : $store;
    }
}
