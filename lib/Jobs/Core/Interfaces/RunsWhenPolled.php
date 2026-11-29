<?php

namespace Siren\Jobs\Core\Interfaces;

/**
 * Marks an executor whose queued job may run its next pass when a screen
 * polls it, on a platform where no worker takes tasks promptly. A person
 * waits on such a job's progress in a dialog, and each pass is short.
 *
 * A poll runs a pass only for a caller with update access on the
 * executor's access class, the access that starts such a job. A caller who
 * only reads it only reads it. A pass run in a poll runs as a
 * {@see \Siren\Jobs\Service\Services\PolledPass}, which the executor
 * reads to keep the pass short enough to answer the poll quickly.
 *
 * @see \Siren\Jobs\Core\Events\JobPolled
 */
interface RunsWhenPolled
{
}
