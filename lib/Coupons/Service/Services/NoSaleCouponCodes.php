<?php

namespace Siren\Coupons\Service\Services;

use Siren\Coupons\Core\Interfaces\SaleCouponCodes;

/**
 * Where there is no store to ask, as on Siren Cloud: no order types, and no
 * order names a code. Siren Cloud's own sales kept no coupon codes before
 * coupon uses, so there is nothing to read back.
 */
final class NoSaleCouponCodes implements SaleCouponCodes
{
    public function codesForOrder(string $orderType, string $orderId): array
    {
        return [];
    }

    public function orderTypes(): array
    {
        return [];
    }

    public function isReady(): bool
    {
        return true;
    }
}
