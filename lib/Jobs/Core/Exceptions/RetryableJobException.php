<?php

namespace Siren\Jobs\Core\Exceptions;

/**
 * Thrown by an executor, or by what it runs, when this try failed in a way
 * the next one may not, such as a mail transport that timed out.
 *
 * Only an executor that implements
 * {@see \Siren\Jobs\Core\Interfaces\RetriesFailedJobs} gets another try for
 * it. For any other executor it fails the job like any other throw.
 */
class RetryableJobException extends \RuntimeException
{
    /**
     * @param int|null $retryAfterSeconds How long to wait before the next try, when the executor knows better than its policy.
     */
    public function __construct(
        string $message,
        protected ?int $retryAfterSeconds = null,
        ?\Throwable $previous = null
    ) {
        parent::__construct($message, 0, $previous);
    }

    public function getRetryAfterSeconds(): ?int
    {
        return $this->retryAfterSeconds;
    }
}
