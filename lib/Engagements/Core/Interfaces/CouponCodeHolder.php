<?php

namespace Siren\Engagements\Core\Interfaces;

/**
 * Answers `coupon:CODE` in the REST API, where a caller names a collaborator
 * by a coupon code without naming a store.
 */
interface CouponCodeHolder
{
    /**
     * The collaborator the code credits, or null when no live coupon with
     * that code is linked, or when the coupons with that code the caller can
     * reach credit different collaborators, or none.
     */
    public function soleHolderOf(string $code): ?int;
}
