<?php

namespace Siren\Jobs\Core\Interfaces;

use Siren\Jobs\Core\Models\JobRetryPolicy;

/**
 * A {@see JobExecutor} whose jobs are tried again after a failure that may
 * clear on its own, such as a mail transport that is down for a while.
 *
 * Retrying is opt in. An executor without this interface keeps the old rule:
 * any throw fails the job at once. With it, only a
 * {@see \Siren\Jobs\Core\Exceptions\RetryableJobException} earns another try.
 * Any other throw is a failure that can't clear, such as a missing template
 * or a record that was deleted, and still fails the job at once.
 *
 * The framework holds the job between tries through the platform's
 * {@see \Siren\Core\Interfaces\DelayedTaskStrategy}, so no worker sleeps on
 * it. A job that runs out of tries is marked failed with the last error and
 * stays in the jobs table.
 */
interface RetriesFailedJobs
{
    public function getRetryPolicy(): JobRetryPolicy;
}
