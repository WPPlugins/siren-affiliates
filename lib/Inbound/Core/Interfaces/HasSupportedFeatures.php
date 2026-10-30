<?php

namespace Siren\Inbound\Core\Interfaces;

/**
 * An inbound source that says what it provides, as
 * {@see \Siren\Extensions\Core\Enums\Features} values, the way a WordPress
 * extension does through `getSupports()`.
 *
 * A Property's capabilities in Siren Cloud include what its connected
 * inbound sources provide. A source that reads coupon codes from its orders
 * provides `coupons`, so the coupon screens show for that Property.
 */
interface HasSupportedFeatures
{
    /**
     * @return list<string>
     */
    public function getSupportedFeatures(): array;
}
