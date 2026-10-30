<?php

namespace Siren\Commerce\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Commerce\Models\StoreProduct;

/**
 * A store's product changed: a rename, a new SKU, a trip to or from the trash,
 * an archive or a restore.
 *
 * The integration raises it from its own platform hooks, a connected site
 * forwards it, and an inbound webhook becomes it. One core listener writes
 * Siren's record of the product. Nothing waits for an answer.
 *
 * Every save raises it, so an ordinary save with nothing Siren keeps changes
 * nothing.
 */
final class ProductUpdated implements Event
{
    /**
     * @param int $propertyId The Property whose store it is: 0 on a standalone install, the site's Property when a connected site forwards it, the connection's Property for a webhook.
     */
    public function __construct(
        protected readonly int $propertyId,
        protected readonly StoreProduct $product
    ) {
    }

    public function getPropertyId(): int
    {
        return $this->propertyId;
    }

    public function getProduct(): StoreProduct
    {
        return $this->product;
    }

    public static function getId(): string
    {
        return 'product_updated';
    }
}
