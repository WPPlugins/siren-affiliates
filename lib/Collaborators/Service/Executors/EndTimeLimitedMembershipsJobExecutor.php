<?php

namespace Siren\Collaborators\Service\Executors;

use DateTimeImmutable;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Collaborators\Core\Services\MembershipTimeLimits;
use Siren\Jobs\Core\Interfaces\JobContext;
use Siren\Jobs\Core\Interfaces\JobExecutor;
use Siren\Jobs\Core\Models\Job;

/**
 * Runs the time limit run as a job, on a standalone WordPress site of any
 * edition.
 *
 * {@see \Siren\WordPress\Integration\Listeners\ScheduleMembershipTimeLimits}
 * enqueues it every hour from wp-cron, as ScheduleCreditHoldExpiry enqueues
 * the credit hold sweep. Siren Cloud runs the same run through its own task
 * instead ({@see \Siren\Collaborators\Service\Handlers\HandleEndTimeLimitedMemberships}).
 *
 * execute() reports progress once before the run, as
 * ReleaseExpiredHoldsJobExecutor does, runs
 * {@see MembershipTimeLimits::run()} with the current time, and merges
 * `{"ended": n}` into the job's result. A throw reaches the jobs framework,
 * which marks the job failed. The run is safe to run twice, so a repeated
 * dispatch is harmless.
 */
class EndTimeLimitedMembershipsJobExecutor implements JobExecutor
{
    public const TYPE = 'end_time_limited_memberships';

    public function __construct(protected readonly MembershipTimeLimits $timeLimits)
    {
    }

    public static function getType(): string
    {
        return self::TYPE;
    }

    public static function getAccessClass(): string
    {
        return Collaborator::class;
    }

    public function execute(Job $job, JobContext $context): void
    {
        // The run is the one step. Reporting before it keeps the job's claim
        // fresh when it starts, as the credit hold sweep does.
        $context->updateProgress($job->getProgress() + [
            JobContext::KEY_TOTAL => $job->getTotalItems(),
            JobContext::KEY_PROCESSED => $job->getProcessedItems(),
            JobContext::KEY_FAILED => $job->getFailedItems(),
        ]);

        $ended = $this->timeLimits->run(new DateTimeImmutable());

        $context->mergeResult(['ended' => $ended]);
    }
}
