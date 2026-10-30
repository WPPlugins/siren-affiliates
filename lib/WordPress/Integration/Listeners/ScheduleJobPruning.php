<?php

namespace Siren\WordPress\Integration\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Jobs\Service\Services\JobRetentionService;
use Throwable;

/**
 * Once a day, through WordPress cron, removes old finished jobs.
 *
 * Every queued email adds a job, so this keeps the jobs table from growing
 * for good and clears sent emails' recipients after a week
 * ({@see \Siren\Jobs\Core\Models\JobRetention}). Siren Cloud runs the same
 * sweep from its durable schedule.
 *
 * @implements CanHandle<\PHPNomad\Core\Events\Ready>
 */
class ScheduleJobPruning implements CanHandle
{
    public const CRON_HOOK = 'siren_prune_jobs';

    /** The first sweep waits an hour, so a site that just updated is not slowed at once. */
    public const FIRST_DELAY_SECONDS = 3600;

    public function __construct(
        protected JobRetentionService $retention,
        protected LoggerStrategy $logger
    ) {
    }

    public function handle(Event $event): void
    {
        if (!wp_next_scheduled(self::CRON_HOOK)) {
            wp_schedule_event(time() + self::FIRST_DELAY_SECONDS, 'daily', self::CRON_HOOK);
        }

        add_action(self::CRON_HOOK, [$this, 'prune']);
    }

    /**
     * Cron callback. A failure is logged and the next day's run tries again,
     * so it never surfaces in the cron runner.
     */
    public function prune(): void
    {
        try {
            $this->retention->sweep();
        } catch (Throwable $e) {
            $this->logger->error('Siren could not remove old background jobs: ' . $e->getMessage());
        }
    }
}
