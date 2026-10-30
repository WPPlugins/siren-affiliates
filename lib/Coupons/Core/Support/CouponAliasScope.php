<?php

namespace Siren\Coupons\Core\Support;

use Siren\Engagements\Core\Services\CouponAliasType;
use Siren\StoreRecords\Core\Support\StoreIdentityFields as Fields;

/**
 * The store a coupon alias's type names, as a coupon identity's scope.
 *
 * Each older spelling keeps its exact meaning, so nothing is guessed:
 *
 * | Alias type                       | Property | Integration |
 * |----------------------------------|----------|-------------|
 * | `coupon@source:wc@property:5`    | 5        | `wc`        |
 * | `coupon@source:wc` (or the wire  | 0        | `wc`        |
 * |  name `coupon-source-wc`)        |          |             |
 * | `coupon@property:5`              | 5        | every       |
 * | `coupon`                         | 0        | every       |
 *
 * Property 0 is a standalone install's one store, or every Property in
 * Siren Cloud, and an empty integration is every integration. Store credit
 * codes (`credit_coupon_{CUR}`) and tracking codes are not coupon aliases
 * and have no scope here.
 */
final class CouponAliasScope
{
    private function __construct(
        public readonly int $propertyId,
        public readonly string $integration
    ) {
    }

    /**
     * The scope of a coupon alias type, or null when the type isn't a
     * coupon's.
     */
    public static function of(string $type): ?self
    {
        $type = CouponAliasType::fromConnectorName(trim($type));

        if (!CouponAliasType::isCoupon($type)) {
            return null;
        }

        return new self(
            CouponAliasType::propertyOf($type) ?? Fields::EVERY_PROPERTY,
            CouponAliasType::sourceOf($type) ?? Fields::EVERY_INTEGRATION
        );
    }
}
