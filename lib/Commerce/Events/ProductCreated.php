<?php

namespace Siren\Commerce\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Commerce\Models\StoreProduct;

/**
 * A product now exists in a store.
 *
 * The integration raises it from its own platform hooks, a connected site
 * forwards it, and an inbound webhook becomes it. One core listener writes
 * Siren's record of the product. Nothing waits for an answer.
 *
 * A created event that arrives after an update is handled the same way, so a
 * late one still lands.
 */
final class ProductCreated implements Event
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
        return 'product_created';
    }
}
