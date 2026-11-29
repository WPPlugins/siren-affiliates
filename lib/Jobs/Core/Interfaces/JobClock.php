<?php

namespace Siren\Jobs\Core\Interfaces;

use DateTime;

/**
 * The time the job system goes by, so a test can move it.
 *
 * A job held to a later time is due when this clock reaches it. Jobs ships in
 * every edition, so it keeps its own clock rather than borrowing the durable
 * queues', which only Siren Cloud has.
 *
 * @see \Siren\Jobs\Service\Services\SystemJobClock
 */
interface JobClock
{
    public function now(): DateTime;
}
