<?php
/**
 * @license GPL-2.0-or-later
 *
 * Modified by Alex Standiford on 29-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\Novatorius\Tasks\MySql\Exceptions;

/**
 * A handler throws this to hand its task BACK to the lane without burning a
 * retry attempt — "I can't do this right now, someone else might, try again
 * later." The voluntary sibling of stale-claim release.
 *
 * The motivating case: an offload worker that farms work out to opportunistic
 * remote capacity (idle gaming-PC GPUs via the compute broker). When no remote
 * agent is around — the machines are in use or asleep — that is not a failure
 * of the WORK, and it must not march the task toward permanently-failed while
 * an in-house worker on the same lane could still do it. The runner requeues
 * with the requested delay and undoes the claim's attempt increment.
 */
class TaskReleasedException extends \RuntimeException
{
    public function __construct(
        string        $message,
        protected int $delaySeconds = 300
    ) {
        parent::__construct($message);
    }

    public function getDelaySeconds(): int
    {
        return $this->delaySeconds;
    }
}
