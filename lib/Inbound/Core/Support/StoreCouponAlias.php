<?php

namespace Siren\Inbound\Core\Support;

use Siren\Engagements\Core\Services\CouponAliasType;

/**
 * The coupon alias type for a source's coupon codes in one Property.
 *
 * Every integration keeps its codes in the same shape, which
 * {@see CouponAliasType} describes: `coupon@source:shopify@property:7` for a
 * Shopify store and `coupon@source:wc@property:5` for a connected WooCommerce
 * site. This keeps the names Cloud's inbound sources have always used.
 */
final class StoreCouponAlias
{
    /** The plain coupon alias type. On its own it names an org-wide code. */
    public const TYPE = CouponAliasType::TYPE;

    /** What separates the type from the store it belongs to. */
    public const STORE_SEPARATOR = CouponAliasType::SOURCE_SEPARATOR;

    /**
     * The alias type for a source's coupon codes in one Property, such as
     * `coupon@source:shopify@property:7`. Without a Property it is the older
     * `coupon@source:shopify`.
     */
    public static function typeFor(string $store, ?int $propertyId = null): string
    {
        return CouponAliasType::forSource($store, $propertyId);
    }

    /**
     * The source an alias type names, or null for any other type. Reads the
     * Property qualifier off first, so both spellings name the source.
     */
    public static function storeOf(string $type): ?string
    {
        return CouponAliasType::sourceOf($type);
    }

    /**
     * A code as Siren keeps it: trimmed and upper-cased, as WooCommerce and EDD keep a coupon code.
     */
    public static function normalize(string $code): string
    {
        return CouponAliasType::normalize($code);
    }
}
