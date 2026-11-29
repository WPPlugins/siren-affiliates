<?php

namespace Siren\WordPress\Integration\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Jobs\Core\Events\JobPolled;
use Siren\Jobs\Core\Interfaces\JobClock;
use Siren\Jobs\Core\Interfaces\RunsWhenPolled;
use Siren\Jobs\Core\Models\Job;
use Siren\Jobs\Core\Tasks\JobTask;
use Siren\Jobs\Service\Services\JobExecutorRegistryService;
use Siren\WordPress\Integration\Services\JobPassHere;
use Throwable;

/**
 * Runs the next pass of a queued job when a screen polls it, for a job
 * whose executor {@see RunsWhenPolled}, such as an enroller's "Run now".
 *
 * On WordPress a job's task is an Action Scheduler action, and Action
 * Scheduler runs only on an admin page load (at most once a minute) or a
 * WP-Cron tick. A dialog polls through the REST API, which starts neither,
 * so a run sat at "Running: 0 of 4 people." until a later page load. Here
 * each poll of such a job that is queued and due runs one pass inline
 * ({@see JobPassHere}), through the same job task handler Action Scheduler
 * calls. The job's claim lets only one of them run a pass, so the action
 * that comes later finds it running or finished and does nothing.
 *
 * A poll runs a pass only for a caller who could have started the job
 * ({@see JobPolled::$pollerMayRun}). A caller who only reads it, such as a
 * viewer, only reads it.
 *
 * @implements CanHandle<JobPolled>
 */
class RunPolledJobNow implements CanHandle
{
    public function __construct(
        protected JobExecutorRegistryService $executors,
        protected JobPassHere $here,
        protected JobClock $clock,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * @param JobPolled $event
     */
    public function handle(Event $event): void
    {
        $job = $event->job;

        if (!$event->pollerMayRun || !$this->due($job) || !$this->executors->find($job->getType()) instanceof RunsWhenPolled) {
            return;
        }

        try {
            $this->here->dispatch(new JobTask($job->getJobId()));
        } catch (Throwable $e) {
            // The poll still answers with the job as it stands.
            $this->logger->error('A polled job\'s pass could not run.', ['jobId' => $job->getJobId(), 'exception' => $e]);
        }
    }

    /** A queued job whose next try is not held for later. */
    protected function due(Job $job): bool
    {
        if ($job->getStatus() !== Job::STATUS_QUEUED) {
            return false;
        }

        $notBefore = $job->getNextAttemptDate();

        return $notBefore === null || $notBefore->getTimestamp() <= $this->clock->now()->getTimestamp();
    }
}
