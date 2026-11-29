<?php

namespace Siren\Jobs\Service\Providers;

use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Jobs\Core\Interfaces\JobContext;
use Siren\Jobs\Core\Interfaces\JobRuntimeContext;
use Siren\Jobs\Core\Models\Job;
use Siren\Jobs\Service\Services\JobService;

/**
 * Default {@see JobRuntimeContext} implementation used by the
 * framework task handler. Executors only see {@see JobContext}; the
 * handler drives terminal transitions through the richer runtime
 * surface.
 *
 * A running job keeps its claim ({@see JobService::renewClaim()}) whenever the
 * executor reports progress, even when the progress is too small to be written.
 *
 * Throttled progress flushing: updateProgress() caches the latest-seen
 * progress map in memory and only writes through when the `processed`
 * delta since the last flush crosses FLUSH_THRESHOLD. finalFlush()
 * forces the last-seen state to disk regardless of threshold — the
 * handler calls it at every boundary (continuation or terminal) so no
 * batch loses its final tick.
 *
 * Result merges are kept in memory and persisted in finalFlush().
 * Continuation payload is stored and applied by the handler after
 * execute() returns.
 */
class DefaultJobContext implements JobRuntimeContext
{
    /** Items processed between forced progress flushes during a batch. */
    public const FLUSH_THRESHOLD = 50;

    private int $lastFlushedProcessed;

    /** @var array<string, mixed> */
    private array $latestProgress;

    /** @var array<string, mixed>|null */
    private ?array $pendingContinuation = null;

    /** Whether the pending continuation waits rather than runs again now. */
    private bool $waiting = false;

    /** @var array<string, mixed> */
    private array $result;

    public function __construct(
        private Job $job,
        private readonly JobService $jobs,
        private readonly ?LoggerStrategy $logger = null
    ) {
        $this->lastFlushedProcessed = $job->getProcessedItems();
        $this->latestProgress = $this->seedProgress($job);
        $this->result = $job->getResult();
    }

    public function updateProgress(array $progress): void
    {
        $this->latestProgress = $progress;
        // A job that reports progress is working, so it keeps its claim, however small the progress is.
        $this->job = $this->jobs->renewClaim($this->job);

        $processed = (int) ($progress[self::KEY_PROCESSED] ?? 0);
        $delta = $processed - $this->lastFlushedProcessed;
        if ($delta < self::FLUSH_THRESHOLD) {
            return;
        }
        $this->job = $this->jobs->flushProgress($this->job, $progress);
        $this->lastFlushedProcessed = $processed;
    }

    public function mergeResult(array $patch): void
    {
        foreach ($patch as $key => $value) {
            $this->result[$key] = $value;
        }
    }

    public function continueAs(array $nextPayload): void
    {
        if ($this->pendingContinuation !== null && $this->logger !== null) {
            $this->logger->warning(
                sprintf(
                    'JobContext::continueAs called twice during the same execute() pass on job %s; the second payload replaces the first.',
                    $this->job->getJobId()
                )
            );
        }
        $this->pendingContinuation = $nextPayload;
        $this->waiting = false;
    }

    public function waitAs(array $nextPayload): void
    {
        $this->continueAs($nextPayload);
        $this->waiting = true;
    }

    /** @return array<string, mixed> */
    public function getResult(): array
    {
        return $this->result;
    }

    public function finalFlush(): Job
    {
        $this->job = $this->jobs->flushProgress($this->job, $this->latestProgress);
        $this->job = $this->jobs->saveResult($this->job, $this->result);
        $this->lastFlushedProcessed = (int) ($this->latestProgress[self::KEY_PROCESSED] ?? 0);
        return $this->job;
    }

    public function getCurrentJob(): Job
    {
        return $this->job;
    }

    /** @return array<string, mixed>|null */
    public function getPendingContinuation(): ?array
    {
        return $this->pendingContinuation;
    }

    public function isWaiting(): bool
    {
        return $this->pendingContinuation !== null && $this->waiting;
    }

    /**
     * Seed the in-memory progress map from what the job already has on
     * disk (progress JSON + counter columns). Counter columns take
     * precedence when the stored progress map is empty so continuation
     * passes don't start from zero after the first flush.
     *
     * @return array<string, mixed>
     */
    private function seedProgress(Job $job): array
    {
        $progress = $job->getProgress();
        $progress[self::KEY_TOTAL] = $progress[self::KEY_TOTAL] ?? $job->getTotalItems();
        $progress[self::KEY_PROCESSED] = $progress[self::KEY_PROCESSED] ?? $job->getProcessedItems();
        $progress[self::KEY_FAILED] = $progress[self::KEY_FAILED] ?? $job->getFailedItems();
        return $progress;
    }
}
