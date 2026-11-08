<?php

namespace Siren\Transactions\Core\Models;

use DateTimeImmutable;

/**
 * One refund as it was written on its transaction: the refund lines added,
 * how much they gave back, and what the transaction is worth after them.
 *
 * @see \Siren\Transactions\Engine\Core\Services\RefundLineRecorder
 */
final class RecordedRefund
{
    /**
     * @param int $transactionId The transaction the refund was written on.
     * @param string $reference The platform's id for the refund, or the one Siren made up.
     * @param bool $referenceFromPlatform Whether the platform gave the id.
     * @param list<array{detailId: int, refundOf: int, refundOfName: string, refundOfType: string, value: int, quantity: int, units: string}> $lines The refund lines written. Each value is negative when money went back to the customer.
     * @param int $amount The money the refund gave back, in minor units. Positive.
     * @param string $units The currency of that amount.
     * @param int $remainingValue What the transaction is worth after the refund, in minor units.
     * @param bool $whole Whether the transaction is worth nothing after the refund.
     * @param int $unmatchedLines How many lines the platform named that matched no sale line. Their money was spread over the order.
     * @param DateTimeImmutable $refundedAt When the refund was recorded.
     * @param string|null $source The platform it came from, such as `shopify`.
     * @param string|null $kind How the platform ended the order. Null when it did not say. {@see \Siren\Commerce\Models\RefundDetails::KINDS}
     */
    public function __construct(
        private readonly int $transactionId,
        private readonly string $reference,
        private readonly bool $referenceFromPlatform,
        private readonly array $lines,
        private readonly int $amount,
        private readonly string $units,
        private readonly int $remainingValue,
        private readonly bool $whole,
        private readonly int $unmatchedLines,
        private readonly DateTimeImmutable $refundedAt,
        private readonly ?string $source = null,
        private readonly ?string $kind = null
    ) {
    }

    public function getKind(): ?string
    {
        return $this->kind;
    }

    public function getTransactionId(): int
    {
        return $this->transactionId;
    }

    public function getReference(): string
    {
        return $this->reference;
    }

    public function isReferenceFromPlatform(): bool
    {
        return $this->referenceFromPlatform;
    }

    /**
     * @return list<array{detailId: int, refundOf: int, refundOfName: string, refundOfType: string, value: int, quantity: int, units: string}>
     */
    public function getLines(): array
    {
        return $this->lines;
    }

    public function getAmount(): int
    {
        return $this->amount;
    }

    public function getUnits(): string
    {
        return $this->units;
    }

    public function getRemainingValue(): int
    {
        return $this->remainingValue;
    }

    public function isWhole(): bool
    {
        return $this->whole;
    }

    public function getUnmatchedLines(): int
    {
        return $this->unmatchedLines;
    }

    public function getRefundedAt(): DateTimeImmutable
    {
        return $this->refundedAt;
    }

    public function getSource(): ?string
    {
        return $this->source;
    }

    /**
     * The ids of the refund lines written.
     *
     * @return list<int>
     */
    public function getDetailIds(): array
    {
        return array_map(fn(array $line) => $line['detailId'], $this->lines);
    }
}
