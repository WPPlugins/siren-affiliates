<?php

namespace Siren\Coupons\Core\Interfaces;

use Siren\Coupons\Core\Models\SaleOrderSummary;

/**
 * Reads a store's own orders, for comparing a recorded sale with the order it
 * may have come from.
 */
interface SaleOrderSummaries
{
    /**
     * The order, or null when it's gone or the store can't read it.
     */
    public function summaryForOrder(string $orderType, string $orderId): ?SaleOrderSummary;

    /**
     * The id of every order of this type that used the code, whatever its
     * status, or null when the store can't say. An id can name an order that's
     * gone, since a store can keep a deleted order's lines.
     *
     * @return list<string>|null
     */
    public function ordersUsingCode(string $orderType, string $code): ?array;
}
