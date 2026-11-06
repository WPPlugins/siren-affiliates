<?php

namespace Siren\Coupons\Database\Service\UpgradeRoutines;

use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Update\Interfaces\UpgradeRoutine;
use Siren\Coupons\Core\Tasks\ImportEarlierSaleCouponUses;
use Siren\Coupons\Service\Services\EarlierCouponUseQueue;

/**
 * Gives the sales Siren recorded before coupon uses (3.6.263) the uses of
 * the coupon codes Siren has records for.
 *
 * Coupon records and coupon uses arrived together, and nothing read the
 * orders behind older sales, so every coupon showed no uses. This queues
 * {@see ImportEarlierSaleCouponUses}, which reads each recorded sale's order
 * and writes the uses straight to the coupon uses table. It runs in a later
 * request, because an update runs while plugins load, before WooCommerce can
 * read an order. Running it again changes nothing. A daily check queues it
 * again while it isn't done (see
 * {@see \Siren\Coupons\Database\Service\Listeners\ResumeEarlierSaleCouponUses}).
 */
class QueueEarlierSaleCouponUses implements UpgradeRoutine
{
    public function __construct(
        protected EarlierCouponUseQueue $queue,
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
            $this->queue->queue();
        } catch (\Throwable $e) {
            $this->logger->error('The coupon uses of earlier sales could not be queued.', ['error' => get_class($e)]);
        }
    }
}
