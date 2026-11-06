<?php

namespace Siren\WordPress\Extensions\WooCommerce\Services;

/**
 * How Siren reads a WooCommerce variation: its parent, and its own SKU.
 *
 * A subscription's variations, which WooCommerce Subscriptions sells, report
 * the type `subscription_variation`, so `is_type('variation')` misses them.
 * A variation with no SKU of its own shows its parent's when read for
 * display, so Siren reads the SKU as stored, and a variation with none has
 * none.
 */
final class WooCommerceVariations
{
    /** The product types WooCommerce and WooCommerce Subscriptions give variations. */
    public const TYPES = ['variation', 'subscription_variation'];

    public static function isVariation(\WC_Product $product): bool
    {
        return $product instanceof \WC_Product_Variation || in_array((string) $product->get_type(), self::TYPES, true);
    }

    /**
     * The parent product's id, or null for a product that is no variation.
     */
    public static function parentIdOf(\WC_Product $product): ?string
    {
        if (!self::isVariation($product)) {
            return null;
        }

        $parentId = (int) $product->get_parent_id();

        return $parentId > 0 && $parentId !== (int) $product->get_id() ? (string) $parentId : null;
    }

    /**
     * The product's own SKU, empty when a variation has none of its own.
     */
    public static function skuOf(\WC_Product $product): string
    {
        return (string) (self::isVariation($product) ? $product->get_sku('edit') : $product->get_sku());
    }
}
