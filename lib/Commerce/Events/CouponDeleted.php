<?php

namespace Siren\Commerce\Events;

use DateTime;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Commerce\Models\StoreCoupon;

/**
 * The store deleted a coupon or moved it to the trash. The code may be left out.
 *
 * It says what happened in the store and asks for nothing back. The
 * integration is its own id, such as `wc`, and the time is when the store
 * made the change, so a late event never undoes a newer one. Siren's coupon
 * records listen and keep their identity for this store coupon in step.
 */
final class CouponDeleted implements Event
{
    public readonly DateTime $changedAt;

    /**
     * @param int|null $propertyId The store's Property, when the sender names it, such as Siren Cloud rebuilding a connected site's event. Null is the current store.
     */
    public function __construct(
        public readonly string $integration,
        public readonly StoreCoupon $coupon,
        ?DateTime $changedAt = null,
        public readonly ?int $propertyId = null
    ) {
        $this->changedAt = $changedAt ?? new DateTime();
    }

    public static function getId(): string
    {
        return 'coupon_deleted';
    }
}
