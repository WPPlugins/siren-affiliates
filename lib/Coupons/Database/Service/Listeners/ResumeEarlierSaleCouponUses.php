<?php

namespace Siren\Coupons\Database\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Coupons\Service\Services\EarlierCouponUseQueue;

/**
 * Once a day, through WordPress cron, queues the import of earlier sales'
 * coupon uses again when it isn't done and has stalled, such as after its
 * task was lost. A request only checks the cron schedule, which WordPress
 * loads anyway, so nothing is read on every page.
 *
 * WordPress only. Siren Cloud and the test harness load the same package
 * without WordPress.
 *
 * @implements CanHandle<\PHPNomad\Core\Events\Ready>
 */
class ResumeEarlierSaleCouponUses implements CanHandle
{
    public const CRON_HOOK = 'siren_resume_earlier_coupon_uses';

    /** The first check waits an hour, so the update's own run goes first. */
    public const FIRST_DELAY_SECONDS = 3600;

    public function __construct(
        protected EarlierCouponUseQueue $queue,
        protected LoggerStrategy $logger
    ) {
    }

    public function handle(Event $event): void
    {
        if (!function_exists('add_action') || !function_exists('wp_next_scheduled') || !function_exists('wp_schedule_event')) {
            return;
        }

        add_action(self::CRON_HOOK, [$this, 'resume']);

        if (!wp_next_scheduled(self::CRON_HOOK)) {
            wp_schedule_event(time() + self::FIRST_DELAY_SECONDS, 'daily', self::CRON_HOOK);
        }
    }

    /** Cron callback. A failure is logged and the next day's check tries again. */
    public function resume(): void
    {
        try {
            $this->queue->resumeIfStalled();
        } catch (\Throwable $e) {
            $this->logger->warning('Siren could not check the import of earlier coupon uses.', ['error' => get_class($e)]);
        }
    }
}
