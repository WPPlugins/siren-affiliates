<?php

namespace Siren\WordPress\Integration\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Reporting\Service\Services\ConnectionHealthService;
use Throwable;

/**
 * Every hour, through WordPress cron, scans the site's connections and
 * checks the idle ones.
 *
 * The scan and its records are shared with Siren Cloud, which runs it from
 * its durable schedule. A WordPress site is its own store, so it watches no
 * connections today and the scan records nothing, but it runs the same way.
 *
 * @implements CanHandle<\PHPNomad\Core\Events\Ready>
 */
class ScheduleConnectionHealthCheck implements CanHandle
{
    public const CRON_HOOK = 'siren_check_connection_health';

    /** The first scan waits an hour, so a site that just updated is not slowed at once. */
    public const FIRST_DELAY_SECONDS = 3600;

    public function __construct(
        protected ConnectionHealthService $health,
        protected LoggerStrategy $logger
    ) {
    }

    public function handle(Event $event): void
    {
        if (!wp_next_scheduled(self::CRON_HOOK)) {
            wp_schedule_event(time() + self::FIRST_DELAY_SECONDS, 'hourly', self::CRON_HOOK);
        }

        add_action(self::CRON_HOOK, [$this, 'check']);
    }

    /**
     * Cron callback. A failure is logged and the next hour's scan tries
     * again, so it never surfaces in the cron runner.
     */
    public function check(): void
    {
        try {
            $this->health->scan();
        } catch (Throwable $e) {
            $this->logger->error('Siren could not scan its connections: ' . $e->getMessage());
        }
    }
}
