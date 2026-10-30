<?php

namespace Siren\Coupons\Core\Services;

use Siren\Coupons\Core\Interfaces\CouponMatchContext;
use Siren\StoreRecords\Core\Support\StoreIdentityFields as Fields;

/**
 * A standalone install is one store: Property 0, and the integration the
 * coupon use named.
 */
final class StandaloneCouponMatchContext implements CouponMatchContext
{
    public function propertyId(): int
    {
        return Fields::EVERY_PROPERTY;
    }

    public function integration(?string $named): ?string
    {
        return $named;
    }

    /** @inheritDoc */
    public function inboundIntegrations(): array
    {
        return [];
    }
}
