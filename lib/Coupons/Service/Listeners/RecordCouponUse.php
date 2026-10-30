<?php

namespace Siren\Coupons\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Commerce\Events\CouponApplied;
use Siren\Coupons\Service\Services\CouponUseRecorder;
use Throwable;

/**
 * Records each coupon use against Siren's coupon records, on the shopper's
 * opportunity. On WooCommerce and Easy Digital Downloads that's at the cart,
 * before the order exists. The sale links to the use when it's recorded.
 *
 * A failure is logged and never stops the coupon use from crediting.
 *
 * @implements CanHandle<CouponApplied>
 */
class RecordCouponUse implements CanHandle
{
    public function __construct(
        protected CouponUseRecorder $uses,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * @param CouponApplied $event
     */
    public function handle(Event $event): void
    {
        try {
            $this->uses->recordUse($event->getCode(), $event->getSource(), $event->getOpportunity()->getId());
        } catch (Throwable $e) {
            $this->logger->warning('Siren could not record a coupon use.', ['code' => $event->getCode(), 'reason' => $e->getMessage()]);
        }
    }
}
