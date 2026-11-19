<?php

namespace Siren\Jobs\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Jobs\Core\Models\Job;

/**
 * An email job ended without sending, because its composer said the email
 * is no longer wanted ({@see \Siren\Jobs\Core\Exceptions\EmailNoLongerWantedException}).
 *
 * It names the job and the reason, so a feature can note the skip on its
 * own records. It never carries the email itself.
 *
 * @see \Siren\Jobs\Service\Executors\SendEmailJobExecutor Raises it.
 */
final class EmailJobSkipped implements Event
{
    /**
     * @param string $reason An {@see \Siren\Jobs\Core\Exceptions\EmailNoLongerWantedException} reason.
     */
    public function __construct(public readonly Job $job, public readonly string $reason)
    {
    }

    public static function getId(): string
    {
        return 'siren_email_job_skipped';
    }
}
