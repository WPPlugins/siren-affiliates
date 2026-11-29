<?php

namespace Siren\Jobs\Core\Exceptions;

/**
 * Thrown when a write of a run finds that the job no longer carries the run's
 * claim mark, because another worker took the job over after the run's lease
 * ended. The run stops. The job belongs to the worker that took it, so the
 * task handler logs this and never turns it into a write to the job.
 *
 * An executor that catches every throwable must let this one through.
 */
class ClaimLostException extends \RuntimeException
{
    public function __construct(private readonly string $jobId, ?\Throwable $previous = null)
    {
        parent::__construct(sprintf('Job %s was taken over by another worker, so this run no longer owns it.', $jobId), 0, $previous);
    }

    public function getJobId(): string
    {
        return $this->jobId;
    }
}
