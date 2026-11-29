<?php

namespace Siren\Jobs\Core\Exceptions;

use DateTimeInterface;

/**
 * Thrown by an {@see \Siren\Jobs\Core\Interfaces\EmailComposer} when the email
 * it was asked to build is not due to go out yet, and should be looked at
 * again later. The mail pause is one case. The email is still wanted.
 *
 * It is not a failure, a skip or a try. The email job sends nothing and puts
 * itself back in the queue until the time, and the retry policy never sees it.
 * The first time a job holds, it raises
 * {@see \Siren\Jobs\Core\Events\EmailJobHeld}.
 *
 * A sibling of {@see EmailNoLongerWantedException}.
 *
 * @see \Siren\Jobs\Service\Executors\SendEmailJobExecutor Holds the job.
 */
final class EmailHeldException extends \RuntimeException
{
    /**
     * @param string $reason Why the email waits, such as `paused`. The first hold announces it.
     * @param DateTimeInterface $until When to look again.
     */
    public function __construct(public readonly string $reason, public readonly DateTimeInterface $until, string $message = '')
    {
        parent::__construct($message !== '' ? $message : 'The email is held until ' . $until->format(DateTimeInterface::ATOM) . ': ' . $reason);
    }
}
