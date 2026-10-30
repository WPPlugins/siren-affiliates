<?php

namespace Siren\EventForwarding\Core\Services;

/**
 * Whether a sale on a Property may still count product owners kept under the
 * plain product type, such as `shopify_product`, when none are kept under the
 * Property's own type.
 *
 * A connected WordPress site's owners mapped before it connected (plain
 * `wc_product`) always count for its forwarded sales, so this default allows
 * every fallback. Siren Cloud binds a stricter rule for its inbound sources,
 * whose plain owners belong to every Property of the source at once.
 *
 * @see \Siren\Inbound\Service\Services\InboundPlainProductOwnersFallback
 */
class PlainProductOwnersFallback
{
    /**
     * @param string $source The sale's source, such as `wc` or `shopify`.
     * @param int $propertyId The Property the sale is on.
     */
    public function allows(string $source, int $propertyId): bool
    {
        return true;
    }
}
