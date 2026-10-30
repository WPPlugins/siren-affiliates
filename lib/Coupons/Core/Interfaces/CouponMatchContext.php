<?php

namespace Siren\Coupons\Core\Interfaces;

/**
 * Where the current coupon use happened, for the coupon matcher: the store's
 * Property and the integration the code came from.
 *
 * A standalone install is one store, Property 0, and the sender names the
 * integration. Siren Cloud reads the Property a connected site or inbound
 * source wrote under, and an inbound order's store when the sender named no
 * integration.
 */
interface CouponMatchContext
{
    /**
     * The Property, 0 on a standalone install, or null when no store is known.
     */
    public function propertyId(): ?int;

    /**
     * The integration the code came from: the one the sender named, or the
     * store the current request is about, or null when neither is known.
     */
    public function integration(?string $named): ?string;

    /**
     * The integrations that are inbound sources, such as `shopify` and
     * `stripe`, from the sources Siren has registered. A site's older
     * Property-wide codes never credit them. Empty where there are none.
     *
     * @return list<string>
     */
    public function inboundIntegrations(): array;
}
