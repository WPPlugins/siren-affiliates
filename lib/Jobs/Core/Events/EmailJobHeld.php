<?php

namespace Siren\Jobs\Core\Events;

use DateTimeInterface;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Jobs\Core\Models\Job;

/**
 * An email job held itself for the first time, because its email is not due to
 * go out yet. Raised once per job, so a long wait writes one note and a later
 * hold of the same job raises nothing.
 *
 * @see \Siren\Jobs\Service\Executors\SendEmailJobExecutor
 */
final class EmailJobHeld implements Event
{
    public function __construct(
        public readonly Job $job,
        public readonly string $reason,
        public readonly DateTimeInterface $until
    ) {
    }

    public static function getId(): string
    {
        return 'siren_email_job_held';
    }
}
