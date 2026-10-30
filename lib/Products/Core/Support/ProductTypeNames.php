<?php

namespace Siren\Products\Core\Support;

use Siren\EventForwarding\Core\Services\ForwardedBinding;

/**
 * How the older mapping types name the integration a product or a sale
 * belongs to.
 */
final class ProductTypeNames
{
    /**
     * The integration an owner mapping type names, such as `wc` for
     * `wc_product@property:5`, or null for any other kind of link.
     */
    public static function ofOwnerType(string $type): ?string
    {
        $plain = ForwardedBinding::unqualify($type);

        if (!str_ends_with($plain, '_product')) {
            return null;
        }

        $integration = substr($plain, 0, -strlen('_product'));

        return $integration === '' ? null : $integration;
    }

    /**
     * The integration an order type names: `wc` for `wc_order`, `shopify`
     * for `shopify_order@property:7`, `gf` for `gf_form`. Every sale's type
     * is its source and a kind of record.
     */
    public static function ofOrderType(string $bindingType): ?string
    {
        $plain = ForwardedBinding::unqualify($bindingType);
        $cut = strrpos($plain, '_');

        if ($cut === false || $cut === 0) {
            return null;
        }

        return substr($plain, 0, $cut);
    }
}
