<?php

namespace Siren\Inbound\Core\Models;

/**
 * Whether a refund covers the whole order, and the amounts that decided it.
 *
 * @see \Siren\Inbound\Service\Services\RefundCoverageResolver
 */
final class RefundAssessment
{
    private bool $whole;
    private ?int $refundedAmount;
    private ?int $orderAmount;
    private string $reason;
    private ?int $amountInOrderCurrency;

    /**
     * @param bool $whole Whether the refund covers the whole order.
     * @param int|null $refundedAmount The amount refunded, in minor units, when it could be read.
     * @param int|null $orderAmount The order amount it was compared with, in minor units, when known.
     * @param string $reason Why, in a sentence a merchant can read.
     * @param int|null $amountInOrderCurrency The amount refunded in the currency the order was recorded in, when it could be put in it.
     */
    private function __construct(bool $whole, ?int $refundedAmount, ?int $orderAmount, string $reason, ?int $amountInOrderCurrency = null)
    {
        $this->amountInOrderCurrency = $amountInOrderCurrency;
        $this->whole = $whole;
        $this->refundedAmount = $refundedAmount;
        $this->orderAmount = $orderAmount;
        $this->reason = $reason;
    }

    public static function whole(?int $refundedAmount, ?int $orderAmount, string $reason, ?int $amountInOrderCurrency = null): self
    {
        return new self(true, $refundedAmount, $orderAmount, $reason, $amountInOrderCurrency);
    }

    public static function partial(?int $refundedAmount, ?int $orderAmount, string $reason, ?int $amountInOrderCurrency = null): self
    {
        return new self(false, $refundedAmount, $orderAmount, $reason, $amountInOrderCurrency);
    }

    /**
     * The amount refunded in the currency the order was recorded in, or null
     * when it could not be read or put in that currency.
     */
    public function getAmountInOrderCurrency(): ?int
    {
        return $this->amountInOrderCurrency;
    }

    public function isWhole(): bool
    {
        return $this->whole;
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
}
