<?php

namespace Siren\Transactions\Engine\Service;

use Siren\Vendor\PHPNomad\Events\Interfaces\HasListeners;
use Siren\Vendor\PHPNomad\Loader\Interfaces\HasClassDefinitions;
use Siren\Vendor\PHPNomad\Tasks\Interfaces\HasTaskHandlers;
use Siren\Commerce\Events\EarlierOrderRefundsFound;
use Siren\Transactions\Core\Interfaces\HistoricalOrderRefunds;
use Siren\Transactions\Core\Interfaces\HistoricalRefundRepair;
use Siren\Transactions\Core\Tasks\BackfillRefundLines;
use Siren\Transactions\Engine\Core\Listeners\RecordEarlierOrderRefunds;
use Siren\Transactions\Engine\Core\Services\HistoricalRefundRepairService;
use Siren\Transactions\Engine\Service\Handlers\HandleBackfillRefundLines;
use Siren\Transactions\Engine\Service\Services\NoHistoricalOrderRefunds;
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
final class Initializer implements HasListeners, HasClassDefinitions, HasTaskHandlers
{
    /** @inheritDoc */
    public function getClassDefinitions(): array
    {
        return [
            // One refund of a transaction at a time. See TransactionRefundLock.
            LockedTransactionRefunds::class => TransactionRefundLock::class,
            // Refunds made before refund lines existed. A platform that can
            // read its orders binds its own reader over this one.
            NoHistoricalOrderRefunds::class => HistoricalOrderRefunds::class,
            HistoricalRefundRepairService::class => HistoricalRefundRepair::class,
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
            // A moved store's earlier refunds, written as lines only.
            EarlierOrderRefundsFound::class => RecordEarlierOrderRefunds::class,
        ];
    }

    /** @return array<class-string, class-string> */
    public function getTaskHandlers(): array
    {
        return [
            // The refunds of sales refunded before refund lines existed.
            BackfillRefundLines::class => HandleBackfillRefundLines::class,
        ];
    }
}
