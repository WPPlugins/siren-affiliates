<?php

namespace Siren\Coupons\Core\Interfaces;

/**
 * Reads the coupon codes a store's own order used, for a sale Siren
 * recorded before it kept coupon uses. The order is the one the sale's
 * mapping row names, such as `wc_order` and the order number.
 */
interface SaleCouponCodes
{
    /**
     * The codes the order used, each once, or none when the order is gone or
     * the store can't read it.
     *
     * @return list<string>
     */
    public function codesForOrder(string $orderType, string $orderId): array;

    /**
     * The order types this store can read, in the order they are read.
     *
     * @return list<string>
     */
    public function orderTypes(): array;

    /** Whether the store can read its orders yet in this request. */
    public function isReady(): bool;
}
