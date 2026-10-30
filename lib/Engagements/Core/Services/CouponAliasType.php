<?php

namespace Siren\Engagements\Core\Services;

use Siren\EventForwarding\Core\Services\ForwardedBinding;

/**
 * The alias type a coupon code is kept under, the same for every integration.
 *
 * A coupon code belongs to the integration that made it: a WooCommerce
 * coupon, an Easy Digital Downloads discount, a LifterLMS coupon, a North
 * Commerce coupon, a Shopify discount code, a Stripe promotion code. Siren
 * never makes or reads the platform's coupon. It keeps only the binding that
 * ties a code to a collaborator, as a collaborator alias, and that binding
 * names the integration and the Property the code belongs to:
 *
 *     coupon@source:{integration}@property:{N}
 *
 * such as `coupon@source:wc@property:5` for a connected WooCommerce site and
 * `coupon@source:shopify@property:7` for a Shopify store. A store that runs
 * Siren itself has no Properties, so it keeps the same shape without one,
 * `coupon@source:wc`.
 *
 * The integration is the key the codebase already names it by: `wc`, `edd`,
 * `llms` and `nc` for the WordPress platforms, as their order mappings
 * (`wc_order`) do, and the inbound source's slug, `shopify` or `stripe`.
 *
 * A code is held once per integration on a Property, so SAVE10 in WooCommerce
 * and SAVE10 in Shopify are two bindings, each with its own collaborator. A
 * sale looks its code up in its own integration's namespace first, then as an
 * org-wide code under the plain `coupon` type
 * ({@see \Siren\Engagements\Core\Interfaces\CouponAliasScope}).
 *
 * Older rows keep older spellings until the boot-time move renames them:
 * `coupon@property:5` for a connected site's code, `coupon@source:shopify` for
 * a source's code from before Properties, and plain `coupon` for a code a
 * WordPress site bound before this shape. Lookups still find each of them.
 */
final class CouponAliasType
{
    /** The plain coupon alias type. On its own it names an org-wide code. */
    public const TYPE = 'coupon';

    /** What separates the type from the integration it belongs to. */
    public const SOURCE_SEPARATOR = ForwardedBinding::SOURCE_SEPARATOR;

    /** An integration key: lower-case letters, digits, underscores and hyphens. */
    public const SOURCE_PATTERN = '/^[a-z0-9_-]{1,32}\z/';

    /**
     * How a connected site names an integration's coupon type to Siren Cloud.
     * Cloud takes only letters, digits, underscores and hyphens from a site,
     * so the site sends `coupon-source-wc` for `coupon@source:wc`, and Cloud
     * reads it back and adds the site's Property.
     */
    public const CONNECTOR_SOURCE_PREFIX = 'coupon-source-';

    /** WooCommerce, as its order mappings name it (`wc_order`). */
    public const WOOCOMMERCE = 'wc';

    /** Easy Digital Downloads (`edd_order`). */
    public const EDD = 'edd';

    /** LifterLMS (`llms_order`). */
    public const LIFTERLMS = 'llms';

    /** North Commerce (`nc_order`). */
    public const NORTH_COMMERCE = 'nc';

    /**
     * The WordPress platforms whose coupon screens carry Siren's panel, and
     * the names a merchant knows them by.
     */
    public const WORDPRESS_PLATFORMS = [
        self::WOOCOMMERCE => 'WooCommerce',
        self::EDD => 'Easy Digital Downloads',
        self::LIFTERLMS => 'LifterLMS',
        self::NORTH_COMMERCE => 'North Commerce',
    ];

    /**
     * The type for an integration's codes, on a Property or, with none, on a
     * store that runs Siren itself: `coupon@source:wc@property:5`, `coupon@source:wc`.
     */
    public static function forSource(string $source, ?int $propertyId = null): string
    {
        return ForwardedBinding::qualify(self::TYPE . self::SOURCE_SEPARATOR . strtolower(trim($source)), $propertyId);
    }

    /**
     * The integration a type names, or null for any other type. Reads the
     * Property qualifier off first, so both spellings name it.
     */
    public static function sourceOf(string $type): ?string
    {
        $prefix = self::TYPE . self::SOURCE_SEPARATOR;
        $type = ForwardedBinding::unqualify($type);

        if (!str_starts_with($type, $prefix)) {
            return null;
        }

        $source = substr($type, strlen($prefix));

        return preg_match(self::SOURCE_PATTERN, $source) === 1 ? $source : null;
    }

    /**
     * The Property a coupon type names, or null for one with none.
     */
    public static function propertyOf(string $type): ?int
    {
        return ForwardedBinding::propertyOf($type);
    }

    /**
     * Whether a type is a coupon type in any of its spellings: `coupon`,
     * `coupon@property:5`, `coupon@source:wc` or `coupon@source:wc@property:5`.
     */
    public static function isCoupon(string $type): bool
    {
        return ForwardedBinding::unqualify($type) === self::TYPE || self::sourceOf($type) !== null;
    }

    /**
     * Whether a key names one of the WordPress platforms.
     */
    public static function isWordPressPlatform(?string $source): bool
    {
        return $source !== null && isset(self::WORDPRESS_PLATFORMS[$source]);
    }

    /**
     * The integration an order's binding type names: `wc_order@property:5`
     * is WooCommerce's, `shopify_order` Shopify's. Null for any other type.
     */
    public static function sourceOfOrderType(?string $bindingType): ?string
    {
        if ($bindingType === null) {
            return null;
        }

        $plain = ForwardedBinding::unqualify($bindingType);

        if (!str_ends_with($plain, '_order')) {
            return null;
        }

        $source = substr($plain, 0, -strlen('_order'));

        return preg_match(self::SOURCE_PATTERN, $source) === 1 ? $source : null;
    }

    /**
     * The name a connected site sends a type under: `coupon-source-wc` for
     * `coupon@source:wc`, and any other type as it is.
     */
    public static function toConnectorName(string $type): string
    {
        $source = self::sourceOf($type);

        return $source !== null && ForwardedBinding::propertyOf($type) === null ? self::CONNECTOR_SOURCE_PREFIX . $source : $type;
    }

    /**
     * The type a connected site's name stands for: `coupon@source:wc` for
     * `coupon-source-wc`, and any other name as it is.
     */
    public static function fromConnectorName(string $name): string
    {
        if (!str_starts_with($name, self::CONNECTOR_SOURCE_PREFIX)) {
            return $name;
        }

        $source = substr($name, strlen(self::CONNECTOR_SOURCE_PREFIX));

        return preg_match(self::SOURCE_PATTERN, $source) === 1 ? self::forSource($source) : $name;
    }

    /**
     * A code as Siren keeps it: trimmed and upper-cased, as WooCommerce and
     * EDD keep a coupon code. Lookups ignore case either way.
     */
    public static function normalize(string $code): string
    {
        return strtoupper(trim($code));
    }
}
