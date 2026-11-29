<?php

namespace Siren\Customers\Core\Interfaces;

/**
 * Says why a store's sales must not name their buyer here.
 *
 * A sale names its buyer so the engine that scores it can record the
 * customer and copy their collaborator links first. A site connected to
 * Siren Cloud scores nothing itself. It forwards the sale, and Cloud names
 * the buyer, so building the buyer here would only read the customer email
 * key, which on a site with no stored key is a request to Cloud, for a fact
 * the forwarder discards.
 *
 * See docs/architecture/enrollers-woocommerce-sale-buyer.md.
 */
interface SaleBuyerHold
{
    /**
     * Why sales name no buyer here, or null when they name one.
     */
    public function reason(): ?string;
}
