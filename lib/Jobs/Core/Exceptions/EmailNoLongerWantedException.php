<?php

namespace Siren\Jobs\Core\Exceptions;

/**
 * Thrown by an {@see \Siren\Jobs\Core\Interfaces\EmailComposer} when the
 * email it was asked to build must not go out any more, because something
 * changed after the job was queued. The recipient switched the email off, or
 * the email itself was switched off.
 *
 * It is not a failure. The email job ends without sending, records why in its
 * result, raises {@see \Siren\Jobs\Core\Events\EmailJobSkipped}, and is never
 * tried again.
 *
 * Every try of an email job composes the email again, so a composer that
 * checks consent in {@see \Siren\Jobs\Core\Interfaces\EmailComposer::compose()}
 * checks it before every try, retries included.
 *
 * @see \Siren\Jobs\Service\Executors\SendEmailJobExecutor Ends the job.
 */
final class EmailNoLongerWantedException extends \RuntimeException
{
    /** The recipient switched this email off for themselves. */
    public const RECIPIENT_OPTED_OUT = 'recipient_opted_out';

    /**
     * The email was switched off. For an application email this covers both
     * the merchant switching the notification off and the recipient switching
     * it off, because the copy that answers cannot tell the two apart.
     */
    public const EMAIL_SWITCHED_OFF = 'email_switched_off';

    /**
     * @param string $reason One of the constants above. The job keeps it as its skip reason.
     */
    public function __construct(public readonly string $reason, string $message = '')
    {
        parent::__construct($message !== '' ? $message : 'The email is no longer wanted: ' . $reason);
    }
}
