<?php

namespace Siren\Commerce\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Transactions\Core\Datastores\Interfaces\HasTransaction;
use Siren\Transactions\Core\Models\Transaction;

/**
 * A platform refunded part of an order whose sale Siren recorded.
 *
 * Unlike {@see RefundTriggered}, this cancels nothing. The commission stays in
 * place, the way a partial refund in WooCommerce leaves the order's status,
 * and so its commission, alone. The event exists so the refund is on the
 * record: a note on the transaction tells the merchant it happened, and they
 * can adjust the commission by hand if they choose.
 *
 * @see \Siren\Notes\Engine\Service\Listeners\CreateNoteForPartialRefundReceived
 * @see \Siren\Inbound\Service\Sources\GenericCommerceSource::mapRefund()
 */
final class PartialRefundReceived implements Event, HasTransaction
{
    /**
     * @param Transaction $transaction The transaction the refund is for.
     * @param string $source The platform it came from, such as `shopify`.
     * @param int|null $refundedAmount The amount refunded, in minor units, when known.
     * @param int|null $orderAmount The order amount, in minor units, when known.
     * @param string $reason Why the refund counts as partial.
     */
    public function __construct(
        private readonly Transaction $transaction,
        private readonly string $source,
        private readonly ?int $refundedAmount,
        private readonly ?int $orderAmount,
        private readonly string $reason
    ) {
    }

    public function getTransaction(): Transaction
    {
        return $this->transaction;
    }

    public function getSource(): string
    {
        return $this->source;
    }

    public function getRefundedAmount(): ?int
    {
        return $this->refundedAmount;
    }

    public function getOrderAmount(): ?int
    {
        return $this->orderAmount;
    }

    public function getReason(): string
    {
        return $this->reason;
    }

    public static function getId(): string
    {
        return 'partial_refund_received';
    }
}
