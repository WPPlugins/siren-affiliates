<?php

namespace Siren\Commerce\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;

/**
 * The coupon codes an earlier order used, read by a moved store's connector
 * for a sale copied to Siren Cloud before coupon uses.
 */
final class EarlierSaleCouponsIdentified implements Event
{
    /**
     * @param string $bindingType The order type, such as `wc_order`, qualified with its Property once it reaches Siren Cloud.
     * @param string $bindingId The order's id at the store.
     * @param list<string> $codes The codes the order used.
     */
    public function __construct(
        private readonly string $bindingType,
        private readonly string $bindingId,
        private readonly array $codes
    ) {
    }

    public function getBindingType(): string
    {
        return $this->bindingType;
    }

    public function getBindingId(): string
    {
        return $this->bindingId;
    }

    /**
     * @return list<string>
     */
    public function getCodes(): array
    {
        return $this->codes;
    }

    public static function getId(): string
    {
        return 'earlier_sale_coupons_identified';
    }
}
