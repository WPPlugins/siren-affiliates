<?php

namespace Siren\Coupons\Service\Services;

use Siren\Coupons\Core\Interfaces\SaleOrderSummaries;
use Siren\Coupons\Core\Models\SaleOrderSummary;

/**
 * Used where no store plugin can answer for its orders.
 */
final class NoSaleOrderSummaries implements SaleOrderSummaries
{
    public function summaryForOrder(string $orderType, string $orderId): ?SaleOrderSummary
    {
        return null;
    }

    public function ordersUsingCode(string $orderType, string $code): ?array
    {
        return null;
    }
}
