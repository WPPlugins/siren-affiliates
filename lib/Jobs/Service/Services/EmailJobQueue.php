<?php

namespace Siren\Jobs\Service\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Tasks\Exceptions\TaskDispatchFailedException;
use Siren\Vendor\PHPNomad\Tasks\Interfaces\TaskStrategy;
use Siren\Jobs\Core\Models\Job;
use Siren\Jobs\Core\Tasks\JobTask;
use Siren\Jobs\Service\Executors\SendEmailJobExecutor;

/**
 * Queues an email to be sent by a job, in place of sending it inline.
 *
 * The email is sent by {@see SendEmailJobExecutor}, which tries again while
 * the mail transport refuses it. The caller names the email by a key it
 * builds from what makes the email one email, such as
 * `collaborator-approval:12:ana@example.com`. Queuing a key that is already
 * queued or sent does nothing, so a repeated request sends one email.
 *
 * Store only ids and settings in `$data`. The kind's composer reads the
 * records and renders the email when the job runs.
 *
 * Inside a unit of work on Siren Cloud the job and its task are written in
 * the same transaction, so a request that fails takes its email with it, and
 * no worker sees the email before the work that asked for it is saved.
 */
class EmailJobQueue
{
    public function __construct(
        protected JobService $jobs,
        protected TaskStrategy $tasks
    ) {
    }

    /**
     * @param string $idempotencyKey What makes this email one email.
     * @param string $kind The {@see \Siren\Jobs\Core\Interfaces\EmailComposer::getKind()} that renders it.
     * @param array<string, mixed> $data What the composer needs, as ids and settings.
     * @return Job|null The job that will send it, or null when the key's email is already queued or sent.
     *
     * @throws DatastoreErrorException
     * @throws TaskDispatchFailedException
     */
    public function queue(string $idempotencyKey, string $kind, string $recipient, array $data = []): ?Job
    {
        $job = $this->jobs->enqueueOnce($idempotencyKey, SendEmailJobExecutor::TYPE, [
            'kind' => $kind,
            'recipient' => $recipient,
            'data' => $data,
        ], $kind);

        if ($job !== null) {
            $this->tasks->dispatch(new JobTask($job->getJobId()));
        }

        return $job;
    }
}
