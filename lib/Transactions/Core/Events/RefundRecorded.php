<?php

namespace Siren\Transactions\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Transactions\Core\Datastores\Interfaces\HasTransaction;
use Siren\Transactions\Core\Models\RecordedRefund;
use Siren\Transactions\Core\Models\Transaction;

/**
 * A refund was written on its transaction as `refund` lines.
 *
 * Raised once per refund, after its lines are saved, for a refund of the
 * whole order and for a refund of part of it. A redelivered refund is not
 * written again and does not raise this again. A refund of part of the order
 * then has its sale's rewards worked out again from the lines. A refund of
 * the whole order rejects them through {@see \Siren\Commerce\Events\RefundTriggered}.
 *
 * @see \Siren\Transactions\Engine\Core\Services\RefundLineRecorder
 * @see \Siren\Incentives\Engine\Service\Listeners\RecalculateObligationsAfterRefund
 */
final class RefundRecorded implements Event, HasTransaction
{
    public function __construct(
        private readonly Transaction $transaction,
        private readonly RecordedRefund $refund
    ) {
    }

    public function getTransaction(): Transaction
    {
        return $this->transaction;
    }

    public function getRefund(): RecordedRefund
    {
        return $this->refund;
    }

    /**
     * Whether the refund left the order worth nothing, so it reverses the whole sale.
     */
    public function isWhole(): bool
    {
        return $this->refund->isWhole();
    }

    public static function getId(): string
    {
        return 'refund_recorded';
    }
}
