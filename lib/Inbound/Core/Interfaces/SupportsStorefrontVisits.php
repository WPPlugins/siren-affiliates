<?php

namespace Siren\Inbound\Core\Interfaces;

use Siren\Inbound\Core\Models\StorefrontAttribution;

/**
 * An inbound source whose storefront can record referral visits itself.
 *
 * Hosted storefronts such as Shopify, and websites that sell through Stripe
 * Payment Links, run no Siren code on the server, so the referral visit has
 * to be recorded from the shopper's browser. A source that
 * implements this names the order attribute that browser code writes the
 * tracking id to, which is the same attribute its sale mapping reads back
 * from the paid order. The connection then gets a public storefront key, a
 * visit endpoint ({@see \Siren\Inbound\Service\Rest\RecordStorefrontVisit}),
 * and, when the source takes them, an order claim endpoint
 * ({@see \Siren\Inbound\Service\Rest\RecordStorefrontOrderClaim}).
 *
 * @see \Siren\Inbound\Core\Models\SourceDefinition::getStorefrontAttribute()
 */
interface SupportsStorefrontVisits
{
    /**
     * The order attribute storefront code writes the tracking id to.
     *
     * @return string|null The attribute name, or null when this source has no storefront visit capture.
     */
    public function getStorefrontAttribute(): ?string;

    /**
     * How this source's storefront visits reach a paid order.
     *
     * @return StorefrontAttribution|null Null when this source has no storefront visit capture.
     */
    public function getStorefront(): ?StorefrontAttribution;
}
