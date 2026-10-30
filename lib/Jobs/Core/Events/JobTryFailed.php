<?php

namespace Siren\Jobs\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Jobs\Core\Models\Job;

/**
 * One try of a job failed. Either the job waits for another try, or it
 * failed for good, out of tries or with a failure no later try can clear.
 *
 * @see \Siren\Jobs\Service\Handlers\JobTaskHandler Raises it.
 */
final class JobTryFailed implements Event
{
    /**
     * @param Job $job The job as it stands after the failure.
     * @param string $reason Why the try failed, as the job records it.
     * @param bool $willRetry Whether the job will be tried again.
     */
    public function __construct(
        public readonly Job $job,
        public readonly string $reason,
        public readonly bool $willRetry
    ) {
    }

    public static function getId(): string
    {
        return 'siren_job_try_failed';
    }
}
