<?php

namespace Siren\Coupons\Database\Service\UpgradeRoutines;

use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Update\Interfaces\UpgradeRoutine;
use Siren\Coupons\Service\Services\CouponRebuild;

/**
 * Queues the read of every coupon the store already holds, after
 * {@see ImportCouponAliases} brought the linked codes over, so renames and
 * deletes are tracked by the store's own id from the start, and the Coupon
 * codes screen lists every code. A store coupon whose code an alias already
 * holds is adopted, not duplicated.
 */
class QueueStoreCouponRebuild implements UpgradeRoutine
{
    public function __construct(
        protected CouponRebuild $rebuild,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * The release that ships the coupon tables, as {@see CreateCouponTables}.
     */
    public static function getTargetVersion(): string
    {
        return '3.6.263';
    }

    public function up(): void
    {
        try {
            $this->rebuild->start();
        } catch (\Throwable $e) {
            $this->logger->warning('Siren could not queue the read of the store\'s coupons.', ['reason' => $e->getMessage()]);
        }
    }
}
