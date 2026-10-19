<?php

namespace Siren\Engagements\Core\Interfaces;

/**
 * The alias types a coupon code is looked up under, for the coupon use being
 * looked at.
 *
 * A store that runs Siren itself holds only its own aliases, so it looks a
 * code up in every namespace. Siren Cloud holds the aliases of every store
 * connected to the organization. A connected store's coupon use there may
 * find only that store's own alias (`coupon@property:5`), then an alias Cloud
 * created for every store (`coupon`), and never another store's.
 */
interface CouponAliasScope
{
    /**
     * The exact alias types to look the code up under, best match first, or
     * null to look in every namespace.
     *
     * @return string[]|null
     */
    public function getCouponAliasTypes(): ?array;
}
