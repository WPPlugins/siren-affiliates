<?php

namespace Siren\Coupons\Core\Models;

/**
 * A code matched at the edge: the Siren coupon it credits through, and the
 * store's identity it named. Everything after the edge works on these ids.
 */
final class CouponMatch
{
    public function __construct(
        public readonly Coupon $coupon,
        public readonly CouponIdentity $identity
    ) {
    }
}
