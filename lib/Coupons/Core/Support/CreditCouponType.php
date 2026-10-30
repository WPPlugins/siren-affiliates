<?php

namespace Siren\Coupons\Core\Support;

use Siren\EventForwarding\Core\Services\ForwardedBinding;
use Siren\StoreRecords\Core\Support\StoreIdentityFields as Fields;

/**
 * A store credit code's alias type, `credit_coupon_{CURRENCY}`, or on a
 * connected site `credit_coupon_{CURRENCY}@property:{id}`: the currency the
 * credit is in and the store it was made at.
 */
final class CreditCouponType
{
    public const PREFIX = 'credit_coupon_';

    private function __construct(
        public readonly string $currency,
        public readonly int $propertyId
    ) {
    }

    /**
     * The credit a type names, or null when it isn't a store credit code's.
     */
    public static function of(string $type): ?self
    {
        $type = trim($type);
        $plain = ForwardedBinding::unqualify($type);

        if (!str_starts_with($plain, self::PREFIX)) {
            return null;
        }

        $currency = substr($plain, strlen(self::PREFIX));

        if ($currency === '' || preg_match('/^[A-Za-z0-9_-]{1,32}\z/', $currency) !== 1) {
            return null;
        }

        return new self($currency, ForwardedBinding::propertyOf($type) ?? Fields::EVERY_PROPERTY);
    }

    public static function typeFor(string $currency): string
    {
        return self::PREFIX . $currency;
    }
}
