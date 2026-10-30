<?php

namespace Siren\Properties\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;

/**
 * A store's coupon code stopped crediting the collaborator who held it,
 * because it was removed or given to someone else.
 *
 * `sourceLabel` is the store's name as people know it, such as Shopify.
 *
 * @see \Siren\Inbound\Service\Services\CouponCodeCatalogService
 */
final class CouponCodeUnassigned implements Event
{
    public function __construct(
        public readonly string $code,
        public readonly string $sourceSlug,
        public readonly int $collaboratorId,
        public readonly ?int $propertyId,
        public readonly string $sourceLabel,
        // The Siren coupon, when the change was made on Siren's coupon
        // records, so its activity shows in the coupon's own feed.
        public readonly ?int $couponId = null,
    ) {
    }

    public static function getId(): string
    {
        return 'coupon_code_unassigned';
    }
}
