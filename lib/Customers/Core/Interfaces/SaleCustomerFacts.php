<?php

namespace Siren\Customers\Core\Interfaces;

use Siren\Commerce\Models\CustomerFact;

/**
 * Reads the customer an order names from the store that took it, for a sale
 * Siren recorded before it kept customer records.
 *
 * A sale is Siren data, so the customer it names is kept. A sale recorded
 * since then keeps its customer as it is recorded. One recorded before then
 * has only the order's id, so the store is asked. Only a platform that holds
 * the store's orders, such as a WordPress site with WooCommerce, can answer.
 */
interface SaleCustomerFacts
{
    /**
     * The customer the order names, or null when it names no one, or the
     * order or its store is not here.
     *
     * @param string $orderType The type the sale's order is kept under, such as `wc_order`.
     * @param string $orderId The store's id for the order.
     */
    public function factFor(string $orderType, string $orderId): ?CustomerFact;

    /**
     * The order types {@see factFor()} can read, such as `wc_order`.
     *
     * @return list<string>
     */
    public function orderTypes(): array;

    /**
     * Whether the store can read its orders yet. Early in a WordPress
     * request, before the store plugin registered its orders, it can't.
     */
    public function isReady(): bool;
}
