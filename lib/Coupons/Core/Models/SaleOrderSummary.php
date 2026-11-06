<?php

namespace Siren\Coupons\Core\Models;

/**
 * What a store's order says about itself, in minor units: enough to compare a
 * recorded sale with it line by line.
 */
final class SaleOrderSummary
{
    /**
     * @param int $total What the buyer paid.
     * @param int $subtotal The items' prices before any discount.
     * @param int $discount The discount taken off, as a positive amount.
     * @param list<string> $itemNames The name of each line item.
     * @param int|null $createdAt When the store took the order, as a Unix time, if it says.
     */
    public function __construct(
        public readonly int $total,
        public readonly int $subtotal,
        public readonly int $discount,
        public readonly array $itemNames,
        public readonly ?int $createdAt
    ) {
    }
}
