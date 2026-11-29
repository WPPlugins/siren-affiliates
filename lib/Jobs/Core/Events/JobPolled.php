<?php

namespace Siren\Jobs\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Jobs\Core\Models\Job;

/**
 * A screen read a job through `GET /jobs/{jobId}`, after the job's access
 * check passed. A listener may move a queued job on before the answer is
 * built, and the answer then reads the job again, but only when
 * `$pollerMayRun` says the caller could have started it: update access on
 * the job's access class, where reading it needs read access.
 *
 * @see \Siren\Jobs\Service\Rest\GetJob Raises it.
 * @see \Siren\WordPress\Integration\Listeners\RunPolledJobNow Moves a queued
 *      job on where no worker takes tasks promptly.
 */
final class JobPolled implements Event
{
    public function __construct(public readonly Job $job, public readonly bool $pollerMayRun)
    {
    }

    public static function getId(): string
    {
        return 'siren_job_polled';
    }
}
