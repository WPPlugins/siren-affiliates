<?php

namespace Siren\Commerce\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Commerce\Models\RefundDetails;
use Siren\Transactions\Core\Datastores\Interfaces\HasTransaction;
use Siren\Transactions\Core\Models\Transaction;

/**
 * A platform refunded part of an order whose sale Siren recorded.
 *
 * The refund is recorded as `refund` lines on the transaction, so its lines
 * add up to what the customer kept. The sale's rewards are then worked out
 * again from those lines: each reward that has not been paid is rejected and
 * replaced by one for the new amount, and a reward that comes to nothing is
 * not replaced. A reward already in a payout that was sent stays as it is.
 * A refund that leaves the order worth nothing is handled as a whole refund.
 *
 * @see \Siren\Transactions\Engine\Core\Listeners\RecordPartialRefundLines
 * @see \Siren\Incentives\Engine\Core\Services\ObligationRecalculationService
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
     * @param RefundDetails|null $refund The refund's id, amount, and lines, as far as the platform says. Null reads as a refund of $refundedAmount.
     */
    public function __construct(
        private readonly Transaction $transaction,
        private readonly string $source,
        private readonly ?int $refundedAmount,
        private readonly ?int $orderAmount,
        private readonly string $reason,
        private readonly ?RefundDetails $refund = null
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

    /**
     * The refund as the platform described it. An event built without
     * details reads as a refund of the refunded amount, with no lines.
     */
    public function getRefund(): RefundDetails
    {
        return ($this->refund ?? new RefundDetails(null, $this->refundedAmount))->withSource($this->refund?->getSource() ?? $this->source);
    }

    public static function getId(): string
    {
        return 'partial_refund_received';
    }
}
