<?php

namespace Siren\Engagements\Core\Services;

use Siren\Engagements\Core\Interfaces\CouponAliasScope;

/**
 * The scope for a store that runs Siren itself, which holds only its own
 * aliases and has no Properties.
 *
 * A coupon use from a known integration looks in that integration's namespace
 * (`coupon@source:wc`), then under the plain `coupon` type, which holds every
 * code the store's coupon screens bound before codes named their integration.
 * A coupon use from an unknown integration looks in every namespace, as the
 * store always has. Siren Cloud binds a scope that keeps a connected store's
 * coupon use to that store's own aliases.
 */
final class UnscopedCouponAliases implements CouponAliasScope
{
    public function getCouponAliasTypes(?string $source = null): ?array
    {
        if ($source === null || preg_match(CouponAliasType::SOURCE_PATTERN, strtolower(trim($source))) !== 1) {
            return null;
        }

        return [CouponAliasType::forSource($source), CouponAliasType::TYPE];
    }
}
