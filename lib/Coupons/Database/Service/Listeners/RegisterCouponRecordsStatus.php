<?php

namespace Siren\Coupons\Database\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Coupons\Database\Service\Contributors\CouponRecordsStatusContributor;
use Siren\Utilities\Core\Events\StatusReportRequested;

/**
 * Adds the coupon records check to the Tools page's status report.
 *
 * @implements CanHandle<StatusReportRequested>
 */
class RegisterCouponRecordsStatus implements CanHandle
{
    public function __construct(protected CouponRecordsStatusContributor $contributor)
    {
    }

    /**
     * @param StatusReportRequested $event
     */
    public function handle(Event $event): void
    {
        $event->addContributor($this->contributor);
    }
}
