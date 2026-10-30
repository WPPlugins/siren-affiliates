<?php

namespace Siren\Commerce\Events;

use DateTime;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Commerce\Models\StoreCoupon;

/**
 * One page of a store's existing coupons, as a rebuild read them, up to 100.
 *
 * It says something true, that the store's coupons were read, and it goes
 * through the same listener as single changes. One event for each page keeps
 * a store with thousands of coupons to a few deliveries.
 */
final class CouponsImported implements Event
{
    public readonly DateTime $changedAt;

    /**
     * @param list<StoreCoupon> $coupons
     * @param int|null $propertyId The store's Property, when the sender names it. Null is the current store.
     */
    public function __construct(
        public readonly string $integration,
        public readonly array $coupons,
        ?DateTime $changedAt = null,
        public readonly ?int $propertyId = null
    ) {
        $this->changedAt = $changedAt ?? new DateTime();
    }

    public static function getId(): string
    {
        return 'coupons_imported';
    }
}
