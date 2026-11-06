<?php

namespace Siren\Commerce\Models;

use DateTimeImmutable;

/**
 * One refund a platform made before Siren wrote refunds as transaction
 * lines, with the date the platform gives for it.
 *
 * The date is the refund's own, so a refund line filled in later shows when
 * the money went back, not when Siren caught up.
 *
 * @see OrderRefundHistory
 */
final class EarlierRefund
{
    public function __construct(
        private readonly RefundDetails $details,
        private readonly ?DateTimeImmutable $refundedAt = null
    ) {
    }

    public function getDetails(): RefundDetails
    {
        return $this->details;
    }

    public function getRefundedAt(): ?DateTimeImmutable
    {
        return $this->refundedAt;
    }
}
