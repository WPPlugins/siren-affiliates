<?php

namespace Siren\Coupons\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Coupons\Service\Executors\CouponRebuildJobExecutor;
use Siren\Jobs\Core\Events\JobExecutorRegistryInitiated;

/**
 * Registers the store coupon rebuild with the jobs framework.
 *
 * @implements CanHandle<JobExecutorRegistryInitiated>
 */
class RegisterCouponJobExecutors implements CanHandle
{
    /**
     * @param JobExecutorRegistryInitiated $event
     */
    public function handle(Event $event): void
    {
        $event->addExecutor(CouponRebuildJobExecutor::class);
    }
}
