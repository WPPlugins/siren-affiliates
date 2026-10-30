<?php

namespace Siren\Obligations\Core\Models;

use DateTimeImmutable;
use Siren\Obligations\Core\Enums\ObligationSupersessionReasons;
use Siren\Transactions\Core\Models\RecordedRefund;

/**
 * What changed a transaction after its rewards were made, for the record of
 * why they were worked out again.
 *
 * @see \Siren\Incentives\Engine\Core\Services\ObligationRecalculationService
 */
final class TransactionChange
{
    /**
     * @param string $reason One of {@see ObligationSupersessionReasons}.
     * @param string|null $reference What changed it, such as the refund's id.
     * @param DateTimeImmutable $occurredAt When it changed.
     * @param int|null $amount The money involved, such as the amount refunded, in minor units.
     * @param string|null $units The currency of that amount.
     */
    public function __construct(
        private readonly string $reason,
        private readonly ?string $reference,
        private readonly DateTimeImmutable $occurredAt,
        private readonly ?int $amount = null,
        private readonly ?string $units = null
    ) {
    }

    public static function fromRefund(RecordedRefund $refund): self
    {
        return new self(
            ObligationSupersessionReasons::Refund,
            $refund->getReference(),
            $refund->getRefundedAt(),
            $refund->getAmount(),
            $refund->getUnits()
        );
    }

    public function getReason(): string
    {
        return $this->reason;
    }

    public function getReference(): ?string
    {
        return $this->reference;
    }

    public function getOccurredAt(): DateTimeImmutable
    {
        return $this->occurredAt;
    }

    public function getAmount(): ?int
    {
        return $this->amount;
    }

    public function getUnits(): ?string
    {
        return $this->units;
    }
}
