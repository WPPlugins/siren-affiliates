<?php

namespace Siren\Coupons\Core\Interfaces;

use Siren\Commerce\Models\StoreCoupon;

/**
 * An integration that can list the coupons its store already holds, so Siren
 * can record them once: during the upgrade that adds coupon records, or a
 * rebuild the merchant starts. It's never read to answer a request.
 *
 * Copied from {@see \Siren\Transactions\Core\Interfaces\HasTransactionSources}:
 * an extension implements it, and Siren finds it through the extension
 * registry.
 */
interface HasCouponRecords
{
    /**
     * The integration id this store's coupon events carry, such as `wc`.
     */
    public function getCouponIntegration(): string;

    /**
     * One page of the store's coupons, oldest first, skipping the first
     * `$offset`. Trashed coupons are included, marked deleted.
     *
     * @param int<0, max> $offset
     * @param int<1, max> $limit
     * @return list<StoreCoupon>
     */
    public function listCoupons(int $offset, int $limit): array;
}
