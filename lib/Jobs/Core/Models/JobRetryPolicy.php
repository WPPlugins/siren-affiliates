<?php

namespace Siren\Jobs\Core\Models;

/**
 * How often, and how far apart, a job whose executor retries is tried again
 * after a failure that may clear on its own.
 *
 * Waits double from {@see $baseDelaySeconds} up to {@see $maxDelaySeconds},
 * the same shape as a durable queue's {@see \Siren\Queues\Core\Models\QueuePolicy}.
 * With the defaults a job is tried ten times over about six hours: one, two,
 * four, eight, sixteen and thirty-two minutes, then once an hour.
 *
 * @see \Siren\Jobs\Core\Interfaces\RetriesFailedJobs
 */
final class JobRetryPolicy
{
    /**
     * @param int $maxAttempts The most tries a job gets, the first one included. One never retries.
     * @param int $baseDelaySeconds The wait after the first failure. Each later wait doubles it.
     * @param int $maxDelaySeconds The longest wait.
     */
    public function __construct(
        public readonly int $maxAttempts = 10,
        public readonly int $baseDelaySeconds = 60,
        public readonly int $maxDelaySeconds = 3600,
    ) {
    }

    /**
     * Whether a job that has failed this many times gets another try.
     */
    public function allowsAnotherAttempt(int $failures): bool
    {
        return $failures < $this->maxAttempts;
    }

    /**
     * The wait after the given number of failures in a row, at least one.
     */
    public function delayAfter(int $failures): int
    {
        $delay = $this->baseDelaySeconds * (2 ** min(30, max(0, $failures - 1)));

        return (int) max(1, min($delay, $this->maxDelaySeconds));
    }
}
