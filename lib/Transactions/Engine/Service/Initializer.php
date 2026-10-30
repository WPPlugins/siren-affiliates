<?php

namespace Siren\Transactions\Engine\Service;

use Siren\Vendor\PHPNomad\Events\Interfaces\HasListeners;
use Siren\Vendor\PHPNomad\Loader\Interfaces\HasClassDefinitions;
use Siren\Transactions\Core\Interfaces\TransactionRefundLock;
use Siren\Transactions\Engine\Service\Services\LockedTransactionRefunds;
use Siren\Commerce\Events\PartialRefundReceived;
use Siren\Commerce\Events\RefundTriggered;
use Siren\Transactions\Engine\Core\Listeners\CancelRefundedTransactions;
use Siren\Transactions\Engine\Core\Listeners\RecordPartialRefundLines;
use Siren\Transactions\Engine\Core\Listeners\RecordWholeRefundLines;

/**
 * The Transactions engine's Service half: the listeners and handlers that do its
 * engine work.
 */
final class Initializer implements HasListeners, HasClassDefinitions
{
    /** @inheritDoc */
    public function getClassDefinitions(): array
    {
        return [
            // One refund of a transaction at a time. See TransactionRefundLock.
            LockedTransactionRefunds::class => TransactionRefundLock::class,
        ];
    }

    /**
     * @return array<class-string<\PHPNomad\Events\Interfaces\Event>, class-string<\PHPNomad\Events\Interfaces\CanHandle<covariant \PHPNomad\Events\Interfaces\Event>>|list<class-string<\PHPNomad\Events\Interfaces\CanHandle<covariant \PHPNomad\Events\Interfaces\Event>>>>
     */
    public function getListeners(): array
    {
        return [
            // A refund is written on its transaction as refund lines, so the
            // transaction adds up to what the customer kept.
            RefundTriggered::class => [CancelRefundedTransactions::class, RecordWholeRefundLines::class],
            PartialRefundReceived::class => RecordPartialRefundLines::class,
        ];
    }
}
