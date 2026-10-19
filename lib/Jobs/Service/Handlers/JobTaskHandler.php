<?php

namespace Siren\Jobs\Service\Handlers;

use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Tasks\Interfaces\CanHandleTask;
use Siren\Vendor\PHPNomad\Tasks\Interfaces\Task;
use Siren\Vendor\PHPNomad\Tasks\Interfaces\TaskStrategy;
use Siren\Jobs\Core\Interfaces\JobRuntimeContext;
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
        private readonly LoggerStrategy $logger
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
            $this->logThrowable($e);
            try {
                // Preserve whatever the executor accumulated before the
                // throw — a recipe import that blew up mid-batch still
                // carries a useful createdEntities summary the user
                // needs to see in the error view.
                $current = $context !== null
                    ? $context->finalFlush()
                    : $this->jobs->getByJobId($job->getJobId());
                $this->jobs->markFailed($current, $e->getMessage());
            } catch (\Throwable $inner) {
                $this->logThrowable($inner);
            }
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
