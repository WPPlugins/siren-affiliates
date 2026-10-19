<?php

namespace Siren\Engagements\Core\Services;

use Siren\Engagements\Core\Interfaces\CouponAliasScope;

/**
 * A coupon code is looked up in every namespace. The default, for a store
 * that holds only its own aliases. Siren Cloud binds a scope that keeps a
 * connected store's coupon use to that store's own aliases.
 */
final class UnscopedCouponAliases implements CouponAliasScope
{
    public function getCouponAliasTypes(): ?array
    {
        return null;
    }
}
