<?php

namespace Siren\Commerce\Models;

/**
 * An order's refunds as its platform keeps them, oldest first, and the
 * order's lines, read to fill in the refund lines of a sale whose refunds
 * came before Siren wrote refunds on transactions.
 *
 * @see \Siren\Transactions\Core\Interfaces\HistoricalRefundRepair
 */
final class OrderRefundHistory
{
    /**
     * @param list<EarlierRefund> $refunds Oldest first.
     * @param list<OrderLineReference> $lines The order's lines, for sale lines recorded without the platform's line id.
     */
    public function __construct(
        private readonly array $refunds = [],
        private readonly array $lines = []
    ) {
    }

    /**
     * @return list<EarlierRefund>
     */
    public function getRefunds(): array
    {
        return $this->refunds;
    }

    /**
     * @return list<OrderLineReference>
     */
    public function getLines(): array
    {
        return $this->lines;
    }

    public function isEmpty(): bool
    {
        return $this->refunds === [] && $this->lines === [];
    }
}
