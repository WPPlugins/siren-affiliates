<?php

namespace Siren\Jobs\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Jobs\Core\Models\Job;

/**
 * An email job's email went to the mail transport, and the job recorded the
 * send.
 *
 * It names the job, whose payload says what kind of email it was and who
 * it went to, so a feature can note the send on its own records. It never
 * carries the email itself.
 *
 * @see \Siren\Jobs\Service\Executors\SendEmailJobExecutor Raises it.
 */
final class EmailJobSent implements Event
{
    public function __construct(public readonly Job $job)
    {
    }

    public static function getId(): string
    {
        return 'siren_email_job_sent';
    }
}
