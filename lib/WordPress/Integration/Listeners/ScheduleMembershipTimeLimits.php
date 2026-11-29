<?php

namespace Siren\WordPress\Integration\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Tasks\Interfaces\TaskStrategy;
use Siren\Collaborators\Service\Executors\EndTimeLimitedMembershipsJobExecutor;
use Siren\Jobs\Core\Tasks\JobTask;
use Siren\Jobs\Service\Services\JobService;

/**
 * Schedules the time limit run on a standalone WordPress site of any
 * edition and drives it every hour.
 *
 * The wp-cron plumbing lives here in the WordPress tier, as
 * {@see ScheduleCreditHoldExpiry} keeps the credit hold sweep's, so the
 * Collaborators module stays free of WordPress calls. Only
 * {@see \Siren\WordPress\Integration\ScheduleMembershipTimeLimitsInitializer}
 * lists it, which every edition's plugin and edition tier list and the
 * connector does not, so no connected site schedules it. A connected
 * site's records live in Siren Cloud, which runs the run for that site's
 * org.
 *
 * On {@see \PHPNomad\Core\Events\Ready} it schedules {@see self::CRON_HOOK}
 * on WordPress's own `hourly` schedule, first an hour from now, when it is
 * not scheduled yet, and binds the hook to {@see dispatchSweep()}.
 *
 * dispatchSweep() enqueues a job of type {@see self::JOB_TYPE} with no
 * input and dispatches a JobTask for it, as ScheduleCreditHoldExpiry does.
 * A failure is passed to logException and swallowed, so the cron runner
 * never sees it. The next hour tries again.
 *
 * @implements CanHandle<\PHPNomad\Core\Events\Ready>
 */
class ScheduleMembershipTimeLimits implements CanHandle
{
    public const CRON_HOOK = 'siren_end_time_limited_memberships';

    public const JOB_TYPE = EndTimeLimitedMembershipsJobExecutor::TYPE;

    public const SCHEDULE_NAME = 'hourly';

    /** The first run is an hour after the schedule is made. */
    private const FIRST_RUN_AFTER_SECONDS = 3600;

    public function __construct(
        protected JobService $jobs,
        protected TaskStrategy $tasks,
        protected LoggerStrategy $logger
    ) {
    }

    public function handle(Event $event): void
    {
        if (!wp_next_scheduled(self::CRON_HOOK)) {
            wp_schedule_event(time() + self::FIRST_RUN_AFTER_SECONDS, self::SCHEDULE_NAME, self::CRON_HOOK);
        }

        add_action(self::CRON_HOOK, [$this, 'dispatchSweep']);
    }

    /**
     * Cron callback: enqueue the run's job and dispatch it.
     */
    public function dispatchSweep(): void
    {
        try {
            $job = $this->jobs->enqueue(self::JOB_TYPE, []);
            $this->tasks->dispatch(new JobTask($job->getJobId()));
        } catch (\Exception $e) {
            $this->logger->logException($e);
        }
    }
}
