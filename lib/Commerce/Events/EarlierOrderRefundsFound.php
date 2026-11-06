<?php

namespace Siren\Commerce\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Commerce\Models\OrderRefundHistory;

/**
 * A store read the refunds of an order whose sale Siren holds, refunds made
 * before Siren wrote refunds as transaction lines.
 *
 * A store moved to Siren Cloud sends this for each of its earlier sales, and
 * Siren Cloud fills in the sale's refund lines from it. It names the order,
 * not a Siren transaction, since the store keeps no transactions of its own.
 * Nothing about a reward changes: those refunds were handled, or not, by the
 * rules of their day.
 *
 * @see \Siren\Transactions\Engine\Core\Listeners\RecordEarlierOrderRefunds
 */
final class EarlierOrderRefundsFound implements Event
{
    public function __construct(
        private readonly string $bindingType,
        private readonly string $bindingId,
        private readonly OrderRefundHistory $history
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

    public function getHistory(): OrderRefundHistory
    {
        return $this->history;
    }

    public static function getId(): string
    {
        return 'earlier_order_refunds_found';
    }
}
