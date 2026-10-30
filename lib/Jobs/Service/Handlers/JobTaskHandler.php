<?php

namespace Siren\Jobs\Service\Handlers;

use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Tasks\Exceptions\TaskDispatchFailedException;
use Siren\Vendor\PHPNomad\Tasks\Interfaces\CanHandleTask;
use Siren\Vendor\PHPNomad\Tasks\Interfaces\Task;
use Siren\Vendor\PHPNomad\Tasks\Interfaces\TaskStrategy;
use Siren\Core\Interfaces\DelayedTaskStrategy;
use Siren\Jobs\Core\Events\JobTryFailed;
use Siren\Jobs\Core\Exceptions\RetryableJobException;
use Siren\Jobs\Core\Interfaces\JobExecutor;
use Siren\Jobs\Core\Interfaces\JobRuntimeContext;
use Siren\Jobs\Core\Interfaces\RetriesFailedJobs;
use Siren\Jobs\Core\Models\Job;
use Siren\Jobs\Core\Tasks\JobTask;
use Siren\Jobs\Service\Providers\DefaultJobContext;
use Siren\Jobs\Service\Services\JobExecutorRegistryService;
use Siren\Jobs\Service\Services\JobService;

/**
 * Framework-owned task handler. Resolves the executor by job type,
 * invokes execute() inside a {@see DefaultJobContext}, then applies
 * the terminal transition based on how execute() exited:
 *
 *  - returned + continueAs called → persist new payload, dispatch another JobTask, stay running.
 *  - returned + waitAs called      → persist new payload, back to queued, dispatch nothing. Whatever the job waits on dispatches its next JobTask.
 *  - returned + no continueAs      → markComplete, unconditional final flush first.
 *  - threw \Throwable              → markFailed with the exception message; any partial progress + result accumulated on the context is flushed first so the frontend can show what landed before the failure.
 *  - threw RetryableJobException   → when the executor retries ({@see RetriesFailedJobs}) and has tries left, back to queued with the failed try counted, and its next JobTask held by the {@see DelayedTaskStrategy} until the policy's wait is over. Otherwise as any other throw.
 *
 * Every failed try is announced ({@see JobTryFailed}), saying whether the
 * job will be tried again, so the feature that queued it can note it.
 *
 * Executors never see TaskStrategy. The handler is the only thing
 * that re-dispatches jobs, which keeps the re-enqueue dance out of
 * every executor.
 *
 * @implements CanHandleTask<JobTask>
 */
class JobTaskHandler implements CanHandleTask
{
    public function __construct(
        private readonly JobService $jobs,
        private readonly JobExecutorRegistryService $executors,
        private readonly TaskStrategy $tasks,
        private readonly LoggerStrategy $logger,
        private readonly DelayedTaskStrategy $delayed,
        private readonly EventStrategy $events
    ) {
    }

    /**
     * @param JobTask $task The framework routes JobTask dispatches here
     *                      via the HasTaskHandlers binding; it never
     *                      hands us an unrelated task class.
     */
    public function handle(Task $task): void
    {
        $job = null;
        try {
            $job = $this->jobs->getByJobId($task->jobId);
        } catch (\Throwable $e) {
            $this->logThrowable($e);
            return;
        }

        if ($job->isTerminal()) {
            return;
        }

        $executor = $this->executors->find($job->getType());
        if ($executor === null) {
            $this->jobs->markFailed($job, sprintf('No executor registered for job type "%s".', $job->getType()));
            return;
        }

        /** @var JobRuntimeContext|null $context */
        $context = null;
        try {
            $job = $this->jobs->markRunning($job);
            $context = new DefaultJobContext($job, $this->jobs);
            $executor->execute($job, $context);

            $continuation = $context->getPendingContinuation();
            if ($continuation !== null) {
                $current = $context->finalFlush();
                $this->jobs->reenqueue($current, $continuation);
                if (!$context->isWaiting()) {
                    $this->tasks->dispatch(new JobTask($current->getJobId()));
                }
                return;
            }

            $current = $context->finalFlush();
            $this->jobs->markComplete($current);
        } catch (\Throwable $e) {
            if (!$this->mayRetry($executor, $e)) {
                $this->logThrowable($e);
            }

            try {
                // Preserve whatever the executor accumulated before the
                // throw — a recipe import that blew up mid-batch still
                // carries a useful createdEntities summary the user
                // needs to see in the error view.
                $current = $context !== null
                    ? $context->finalFlush()
                    : $this->jobs->getByJobId($job->getJobId());
                $this->fail($executor, $current, $e);
            } catch (\Throwable $inner) {
                $this->logThrowable($inner);
            }
        }
    }

    /**
     * Whether the throw earns the job another try under its executor.
     */
    private function mayRetry(JobExecutor $executor, \Throwable $e): bool
    {
        return $e instanceof RetryableJobException && $executor instanceof RetriesFailedJobs;
    }

    /**
     * Marks the job failed, or, for a failure that may clear under an
     * executor that retries, queues it to be tried again after the policy's
     * wait. A job out of tries is failed with the last error and kept.
     */
    private function fail(JobExecutor $executor, Job $job, \Throwable $e): void
    {
        if (!$e instanceof RetryableJobException || !$executor instanceof RetriesFailedJobs) {
            $this->announce($this->jobs->markFailed($job, $e->getMessage()), $e->getMessage(), false);

            return;
        }

        $policy = $executor->getRetryPolicy();
        $attempts = $job->getAttempts() + 1;

        if (!$policy->allowsAnotherAttempt($attempts)) {
            $this->logger->error(sprintf(
                'Job %s (%s) failed %d times and will not be tried again: %s',
                $job->getJobId(),
                $job->getType(),
                $attempts,
                $e->getMessage()
            ));
            $this->announce($this->jobs->markFailed($job, $e->getMessage(), $attempts), $e->getMessage(), false);

            return;
        }

        $delay = $e->getRetryAfterSeconds() ?? $policy->delayAfter($attempts);
        $job = $this->jobs->scheduleRetry($job, $attempts, $e->getMessage(), $delay);

        try {
            $this->delayed->dispatchAfter(new JobTask($job->getJobId()), $delay);
        } catch (TaskDispatchFailedException $dispatch) {
            // Nothing can hold the job until its next try, so it would sit
            // queued forever. It fails now instead, saying why.
            $reason = $e->getMessage() . ' It could not be queued to be tried again: ' . $dispatch->getMessage();
            $this->announce($this->jobs->markFailed($job, $reason, $attempts), $reason, false);

            return;
        }

        $this->logger->warning(sprintf(
            'Job %s (%s) failed on try %d of %d and will be tried again in %d seconds: %s',
            $job->getJobId(),
            $job->getType(),
            $attempts,
            $policy->maxAttempts,
            $delay,
            $e->getMessage()
        ));
        $this->announce($job, $e->getMessage(), true);
    }

    /**
     * Announces a failed try once the job's state is saved. A listener that
     * fails is logged, and never changes what happened to the job.
     */
    private function announce(Job $job, string $reason, bool $willRetry): void
    {
        try {
            $this->events->broadcast(new JobTryFailed($job, $reason, $willRetry));
        } catch (\Throwable $e) {
            $this->logThrowable($e);
        }
    }

    private function logThrowable(\Throwable $e): void
    {
        if ($e instanceof \Exception) {
            $this->logger->logException($e);
            return;
        }
        $this->logger->error(
            sprintf('%s: %s', get_class($e), $e->getMessage()),
            [
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'trace' => $e->getTraceAsString(),
            ]
        );
    }
}
