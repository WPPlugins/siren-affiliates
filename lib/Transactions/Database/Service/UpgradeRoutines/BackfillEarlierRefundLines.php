<?php

namespace Siren\Transactions\Database\Service\UpgradeRoutines;

use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Tasks\Exceptions\TaskDispatchFailedException;
use Siren\Vendor\PHPNomad\Update\Interfaces\UpgradeRoutine;
use Siren\Core\Interfaces\DelayedTaskStrategy;
use Siren\Transactions\Core\Tasks\BackfillRefundLines;

/**
 * Fills in the refund lines of sales refunded before Siren wrote refunds on
 * transactions (October 2026), so those sales show their refunds and what the
 * customer kept.
 *
 * An update runs while plugins load, before WooCommerce or Easy Digital
 * Downloads can read an order, so this only dispatches
 * {@see BackfillRefundLines}, which runs in a later request, a page at a
 * time. It writes refund lines only and changes no reward.
 */
class BackfillEarlierRefundLines implements UpgradeRoutine
{
    public function __construct(
        protected DelayedTaskStrategy $delayed,
        protected LoggerStrategy $logger
    ) {
    }

    public static function getTargetVersion(): string
    {
        return '3.6.266';
    }

    public function up(): void
    {
        try {
            $this->delayed->dispatchAfter(new BackfillRefundLines(), 0);
        } catch (TaskDispatchFailedException $e) {
            $this->logger->logException($e, 'The refunds of earlier sales could not be filled in.');
        }
    }
}
