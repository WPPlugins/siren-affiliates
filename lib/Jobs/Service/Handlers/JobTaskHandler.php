<?php

namespace Siren\Jobs\Service\Handlers;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Tasks\Exceptions\TaskDispatchFailedException;
use Siren\Vendor\PHPNomad\Tasks\Interfaces\CanHandleTask;
use Siren\Vendor\PHPNomad\Tasks\Interfaces\Task;
use Siren\Vendor\PHPNomad\Tasks\Interfaces\TaskStrategy;
use Siren\Core\Interfaces\DelayedTaskStrategy;
use Siren\Jobs\Core\Events\JobTryFailed;
use Siren\Jobs\Core\Exceptions\ClaimLostException;
use Siren\Jobs\Core\Exceptions\RetryableJobException;
use Siren\Jobs\Core\Interfaces\JobClock;
use Siren\Jobs\Core\Interfaces\JobExecutor;
use Siren\Jobs\Core\Interfaces\JobRuntimeContext;
use Siren\Jobs\Core\Interfaces\RetriesFailedJobs;
use Siren\Jobs\Core\Models\Job;
use Siren\Jobs\Core\Models\JobRetryPolicy;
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
 * A task for a job whose `nextAttemptDate` is still ahead of the {@see JobClock}
 * runs nothing. It holds one task for the wait that remains, and a queue that
 * refuses it fails the job. A job is claimed by a conditional change from
 * `queued` to `running` ({@see JobService::claim()}), so when two tasks reach
 * it, only the first runs it. The claim is a lease, and a running job whose
 * lease has passed, because its worker died, is claimed again by the next task
 * that reaches it. A task that loses a claim logs the job id and status, and
 * against a running job it leaves one task at the end of the lease, or claims the
 * job again when the lease has ended by then
 * ({@see afterLostClaim()}). The tasks left for one lease end share a key
 * ({@see LEASE_END_KEY}), so the queue runs them once.
 *
 * A run whose job was taken over by another worker stops with a
 * {@see ClaimLostException} from the write that found out. The handler logs it
 * at warning with the job id and writes nothing, announces nothing and
 * dispatches nothing, since the job belongs to the worker that took it.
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
    /**
     * The tries a job gets when its worker keeps stopping before it finishes,
     * for an executor that sets no retry policy of its own. A takeover counts
     * one ({@see JobService::claim()}).
     */
    public const TAKEOVER_ATTEMPTS = 3;

    /**
     * What a task left for the end of a lease names as its dispatch, followed by
     * the lease end as a timestamp. The queue treats a task's job and dispatch
     * as one piece of work, so the tasks left for one lease end run once.
     */
    public const LEASE_END_KEY = 'lease-end-';

    public function __construct(
        private readonly JobService $jobs,
        private readonly JobExecutorRegistryService $executors,
        private readonly TaskStrategy $tasks,
        private readonly LoggerStrategy $logger,
        private readonly DelayedTaskStrategy $delayed,
        private readonly EventStrategy $events,
        private readonly JobClock $clock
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
        } catch (RecordNotFoundException $e) {
            // The job was deleted after its task was queued, such as a waiting
            // email removed with the person it was for. Nothing is left to run.
            return;
        } catch (\Throwable $e) {
            $this->logThrowable($e);
            return;
        }

        if ($job->isTerminal()) {
            return;
        }

        // A task can reach a job before the job's next attempt is due, such as
        // an old task of a job held again. It runs nothing and holds one task
        // for the wait that remains. Only one claim wins when the held tasks
        // come due, so a duplicate does no harm.
        $notBefore = $job->getNextAttemptDate();
        $wait = $notBefore === null ? 0 : $notBefore->getTimestamp() - $this->clock->now()->getTimestamp();
        if ($wait > 0) {
            $this->holdEarlyTask($job, $wait);
            return;
        }

        $executor = $this->executors->find($job->getType());
        if ($executor === null) {
            $this->jobs->markFailed($job, sprintf('No executor registered for job type "%s".', $job->getType()));
            return;
        }

        /** @var JobRuntimeContext|null $context */
        $context = null;
        // A claim of a running job is a takeover, because its worker's lease ended.
        $takeover = $job->getStatus() === Job::STATUS_RUNNING;
        try {
            $claimed = $this->jobs->claim($job);
            if ($claimed === null) {
                // Another task claimed the job first, or it is running inside its
                // lease, or it finished. This task has nothing to run, unless the
                // job's lease has ended by now.
                $this->logger->debug(sprintf('Job %s was not claimed by this task, so it runs nothing. The job was %s when the task read it.', $job->getJobId(), $job->getStatus()), [
                    'jobId' => $job->getJobId(),
                    'status' => $job->getStatus(),
                ]);
                $claimed = $this->afterLostClaim($job, $takeover);
                if ($claimed === null) {
                    return;
                }
            }
            $job = $claimed;

            if ($this->triesAreSpent($executor, $job, $takeover)) {
                $this->failSpentTakeover($executor, $job);

                return;
            }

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
        } catch (ClaimLostException $lost) {
            // Another worker took the job over, so it is theirs now. Writing
            // to it, even to mark it failed, would undo what they do.
            $this->logClaimLost($lost);
        } catch (\Throwable $e) {
            if (!$this->mayRetry($executor, $e)) {
                $this->logThrowable($e);
            }

            try {
                // Preserve whatever the executor accumulated before the
                // throw — a recipe import that blew up mid-batch still
                // carries a useful createdEntities summary the user
                // needs to see in the error view.
                if ($context !== null) {
                    $current = $context->finalFlush();
                } else {
                    // The claim itself threw, so this task holds no run mark and
                    // the job may belong to another worker by now.
                    $current = $this->jobs->getByJobId($job->getJobId());

                    if (!$this->isUnowned($current)) {
                        $this->logger->warning(sprintf('Job %s was left alone after its claim threw, because it was %s under another worker when the task read it again.', $current->getJobId(), $current->getStatus()), [
                            'jobId' => $current->getJobId(),
                            'status' => $current->getStatus(),
                        ]);

                        return;
                    }
                }
                $this->fail($executor, $current, $e);
            } catch (ClaimLostException $lost) {
                $this->logClaimLost($lost);
            } catch (\Throwable $inner) {
                $this->logThrowable($inner);
            }
        }
    }

    /**
     * After a lost claim, reads the job again and either claims it or leaves
     * one delayed task behind.
     *
     * A job running inside its lease gets one task at the end of the lease. If
     * that job's worker died, the queue's own stale check redelivers the task
     * that lost, and this task takes the job over once the lease ends, so
     * nothing has to sweep for stuck jobs. If the job is alive, it renewed its
     * claim, so this task loses again and leaves the next one, and the chain
     * ends when the job finishes. A task that finds the lease already ended by
     * the re-read claims the job again, since no other task may come for it. If
     * that claim loses too, it leaves a task one second out, which reads the job
     * as it is by then. A job that is not running leaves nothing to wait for. A
     * queue that refuses the task is logged with the job id and never fails the
     * job, which another worker runs.
     *
     * @param bool $takeover Set to whether the job claimed is a running one whose lease ended.
     * @return Job|null The job this task claimed, or null when it has nothing to run.
     */
    private function afterLostClaim(Job $read, bool &$takeover): ?Job
    {
        try {
            $job = $this->jobs->getByJobId($read->getJobId());
        } catch (RecordNotFoundException $e) {
            // The job was deleted after the task read it, so nothing is left to wait for.
            return null;
        } catch (\Throwable $e) {
            $this->logThrowable($e);

            return null;
        }

        $until = $job->getClaimedUntil();

        if ($job->getStatus() !== Job::STATUS_RUNNING || $until === null) {
            return null;
        }

        $wait = $until->getTimestamp() - $this->clock->now()->getTimestamp();

        if ($wait <= 0) {
            $claimed = $this->jobs->claim($job);

            if ($claimed !== null) {
                $takeover = true;

                return $claimed;
            }

            $wait = 1;
        }

        // Tasks left for the same lease end share one key, so of the tasks that
        // lost the same claim only the first to run does anything, and a stack
        // of duplicates leaves one chain. The one-second task has no lease end to name.
        $task = $wait === 1 && $until->getTimestamp() <= $this->clock->now()->getTimestamp()
            ? new JobTask($job->getJobId())
            : new JobTask($job->getJobId(), self::LEASE_END_KEY . $until->getTimestamp());

        try {
            $this->delayed->dispatchAfter($task, $wait);
        } catch (TaskDispatchFailedException $dispatch) {
            $this->logger->error(sprintf('Job %s (%s) is running under a claim, and no task could be left for the end of its lease: %s', $job->getJobId(), $job->getType(), $dispatch->getMessage()), [
                'jobId' => $job->getJobId(),
                'orgId' => $job->getOrgId(),
            ]);
        }

        return null;
    }

    /**
     * Holds one task for the wait that remains of a job a task reached early.
     * A queue that cannot hold it fails the job with the refusal and logs the
     * job id, since a queued job with no task waiting would be stranded.
     */
    private function holdEarlyTask(Job $job, int $wait): void
    {
        $this->logger->debug(sprintf('A task reached job %s %d seconds before it is due, so it holds one for the wait that remains.', $job->getJobId(), $wait), [
            'jobId' => $job->getJobId(),
            'waitSeconds' => $wait,
        ]);

        try {
            $this->delayed->dispatchAfter(new JobTask($job->getJobId()), $wait);
        } catch (TaskDispatchFailedException $dispatch) {
            $reason = 'It could not be queued to run when it is due: ' . $dispatch->getMessage();
            $this->logger->error(sprintf('Job %s (%s) could not be held until it is due and was failed: %s', $job->getJobId(), $job->getType(), $dispatch->getMessage()), [
                'jobId' => $job->getJobId(),
                'orgId' => $job->getOrgId(),
            ]);

            try {
                $this->announce($this->jobs->markFailed($job, $reason), $reason, false);
            } catch (\Throwable $inner) {
                $this->logThrowable($inner);
            }
        }
    }

    /**
     * Whether a takeover has used up the job's tries. Only a takeover is
     * checked, since a queued job claimed for the first time, or for a retry
     * its own failure scheduled, has counted its tries already. An executor
     * that retries keeps its own policy, and any other gets
     * {@see TAKEOVER_ATTEMPTS}.
     */
    private function triesAreSpent(JobExecutor $executor, Job $claimed, bool $takeover): bool
    {
        if (!$takeover) {
            return false;
        }

        $policy = $executor instanceof RetriesFailedJobs ? $executor->getRetryPolicy() : new JobRetryPolicy(self::TAKEOVER_ATTEMPTS);

        return !$policy->allowsAnotherAttempt($claimed->getAttempts());
    }

    /**
     * Fails a job whose worker stopped before finishing on every try, without
     * running it again, and announces the failure as the last.
     */
    private function failSpentTakeover(JobExecutor $executor, Job $claimed): void
    {
        // An executor that retries counts failed tries in the same column, so
        // its tries did not all end with a worker stopping.
        $retries = $executor instanceof RetriesFailedJobs;
        $reason = $retries
            ? sprintf('The job was not run again after %d tries, which ended with its worker stopping or with errors.', $claimed->getAttempts())
            : sprintf('Its worker stopped before finishing, %d times, so the job was not run again.', $claimed->getAttempts());
        $this->logger->error(sprintf($retries ? 'Job %s (%s) was taken over after %d tries and will not be run again.' : 'Job %s (%s) was taken over after its worker stopped %d times and will not be run again.', $claimed->getJobId(), $claimed->getType(), $claimed->getAttempts()), [
            'jobId' => $claimed->getJobId(),
            'orgId' => $claimed->getOrgId(),
        ]);

        try {
            $this->announce($this->jobs->markFailed($claimed, $reason, $claimed->getAttempts()), $reason, false);
        } catch (ClaimLostException $lost) {
            $this->logClaimLost($lost);
        }
    }

    /**
     * Whether nobody owns the job: it is queued, or it is running and its lease
     * has ended. Only then may a task that holds no claim write to it.
     */
    private function isUnowned(Job $job): bool
    {
        if ($job->getStatus() === Job::STATUS_QUEUED) {
            return true;
        }

        $until = $job->getClaimedUntil();

        return $job->getStatus() === Job::STATUS_RUNNING
            && ($until === null || $until->getTimestamp() <= $this->clock->now()->getTimestamp());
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

    /** A run that was taken over stops quietly, with one warning that names the job. */
    private function logClaimLost(ClaimLostException $lost): void
    {
        $this->logger->warning($lost->getMessage() . ' It stopped without writing the job.', ['jobId' => $lost->getJobId()]);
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
