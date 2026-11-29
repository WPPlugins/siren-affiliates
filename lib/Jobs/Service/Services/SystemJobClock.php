<?php

namespace Siren\Jobs\Service\Services;

use DateTime;
use Siren\Jobs\Core\Interfaces\JobClock;

/**
 * The real time.
 */
class SystemJobClock implements JobClock
{
    public function now(): DateTime
    {
        return new DateTime();
    }
}
