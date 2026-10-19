<?php

namespace Siren\Transactions\Core\Interfaces;

/**
 * Says whether a platform order's sale was already taken, so an integration
 * raises it once.
 *
 * A store raises an order's sale from several hooks, such as WooCommerce's
 * new order, processing and completed. A site that runs its own engine knows
 * the sale was taken when the engine linked a transaction to the order. A
 * site connected to Siren Cloud never writes that link for an order whose
 * sale it sent to Cloud, so it also counts the order's forwarded sale.
 */
interface OrderSaleHistory
{
    /**
     * Whether the order's sale was already recorded or sent.
     *
     * @param int|string $orderId The order's id on the platform.
     * @param string $orderType The mapping type of the order, such as `wc_order`.
     */
    public function hasSale(int|string $orderId, string $orderType): bool;
}
