<?php

namespace Siren\Incentives\Engine\Service;

use Siren\Vendor\PHPNomad\Events\Interfaces\HasListeners;
use Siren\Conversions\Core\Events\ConversionRejected;
use Siren\Incentives\Engine\Service\Listeners\RecalculateObligationsAfterRefund;
use Siren\Incentives\Engine\Core\Handlers\RejectObligations;
use Siren\Transactions\Core\Events\RefundRecorded;

/**
 * The Incentives engine: rejecting a rejected conversion's obligations, and
 * working a sale's rewards out again after a refund of part of it.
 */
final class Initializer implements HasListeners
{
    /**
     * @return array<class-string<\PHPNomad\Events\Interfaces\Event>, class-string<\PHPNomad\Events\Interfaces\CanHandle<covariant \PHPNomad\Events\Interfaces\Event>>|list<class-string<\PHPNomad\Events\Interfaces\CanHandle<covariant \PHPNomad\Events\Interfaces\Event>>>>
     */
    public function getListeners(): array
    {
        return [
            ConversionRejected::class => RejectObligations::class,
            RefundRecorded::class => RecalculateObligationsAfterRefund::class,
            // A redelivered refund retries the work, in case it failed the first time.
            \Siren\Transactions\Core\Events\RefundNotRecorded::class => RecalculateObligationsAfterRefund::class,
        ];
    }
}
