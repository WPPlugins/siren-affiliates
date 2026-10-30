<?php

namespace Siren\Engagements\Core\Interfaces;

/**
 * The alias types a coupon code is looked up under, for the coupon use being
 * looked at.
 *
 * A coupon code belongs to the integration that made it, on one Property
 * ({@see \Siren\Engagements\Core\Services\CouponAliasType}). A sale whose
 * integration is known looks its code up in that integration's namespace
 * first, then as an org-wide code under the plain `coupon` type, and never in
 * another integration's or another Property's namespace. Older spellings are
 * looked under in between, so a code saved before the move still credits.
 *
 * A lookup with no integration, such as one from an API call, looks in every
 * namespace a store that runs Siren itself holds.
 */
interface CouponAliasScope
{
    /**
     * The exact alias types to look the code up under, best match first, or
     * null to look in every namespace.
     *
     * @param string|null $source The integration the coupon use came from,
     *                            such as `wc` or `shopify`, or null when unknown.
     * @return string[]|null
     */
    public function getCouponAliasTypes(?string $source = null): ?array;
}
