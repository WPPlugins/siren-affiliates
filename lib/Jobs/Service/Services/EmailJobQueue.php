<?php

namespace Siren\Jobs\Service\Services;

use DateTimeInterface;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Tasks\Exceptions\TaskDispatchFailedException;
use Siren\Vendor\PHPNomad\Tasks\Interfaces\TaskStrategy;
use Siren\Core\Interfaces\DelayedTaskStrategy;
use Siren\Jobs\Core\Interfaces\JobClock;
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
 * An email can be queued to first go out later. The job is stored with that
 * time as its first run, and its task waits in the {@see DelayedTaskStrategy}
 * until then. A time that has come queues the task to run now. A subtype names
 * who queued the job, such as `rule:40`, so they can count what is waiting.
 * It is the kind when the caller names none.
 *
 * Inside a unit of work on Siren Cloud the job and its task are written in
 * the same transaction, so a request that fails takes its email with it, and
 * no worker sees the email before the work that asked for it is saved.
 */
class EmailJobQueue
{
    public function __construct(
        protected JobService $jobs,
        protected TaskStrategy $tasks,
        protected DelayedTaskStrategy $delayed,
        protected JobClock $clock,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * @param string $idempotencyKey What makes this email one email.
     * @param string $kind The {@see \Siren\Jobs\Core\Interfaces\EmailComposer::getKind()} that renders it.
     * @param array<string, mixed> $data What the composer needs, as ids and settings.
     * @param DateTimeInterface|null $firstRunAt When the email first goes out. Null, or a time that has come, sends it now.
     * @param string|null $subtype What files the job, defaulting to the kind.
     * @return Job|null The job that will send it, or null when the key's email is already queued or sent.
     *
     * @throws DatastoreErrorException
     * @throws TaskDispatchFailedException When no queue could hold the task. The job is failed first.
     */
    public function queue(string $idempotencyKey, string $kind, string $recipient, array $data = [], ?DateTimeInterface $firstRunAt = null, ?string $subtype = null): ?Job
    {
        $job = $this->jobs->enqueueOnce($idempotencyKey, SendEmailJobExecutor::TYPE, [
            'kind' => $kind,
            'recipient' => $recipient,
            'data' => $data,
        ], $subtype ?? $kind, [], $firstRunAt);

        if ($job === null) {
            return null;
        }

        $wait = $firstRunAt === null ? 0 : $firstRunAt->getTimestamp() - $this->clock->now()->getTimestamp();

        try {
            if ($wait > 0) {
                $this->delayed->dispatchAfter(new JobTask($job->getJobId()), $wait);
            } else {
                $this->tasks->dispatch(new JobTask($job->getJobId()));
            }
        } catch (TaskDispatchFailedException $e) {
            $this->failUnqueued($job, $e);

            throw $e;
        }

        return $job;
    }

    /**
     * A job stored with no task to run it would stay queued for good, and a
     * replay of its key would find it and queue nothing. It is failed with the
     * refusal instead, which lets {@see JobService::enqueueOnce()} open it
     * again on a replay, and its id is logged.
     */
    protected function failUnqueued(Job $job, TaskDispatchFailedException $refusal): void
    {
        $this->logger->error(sprintf('Email job %s was stored but its task could not be queued, so it was failed: %s', $job->getJobId(), $refusal->getMessage()), [
            'jobId' => $job->getJobId(),
            'orgId' => $job->getOrgId(),
            'type' => $job->getType(),
        ]);

        try {
            $this->jobs->markFailed($job, 'It could not be queued to run: ' . $refusal->getMessage());
        } catch (DatastoreErrorException|RecordNotFoundException $e) {
            $this->logger->error(sprintf('Email job %s could not be failed after its task was refused, so it stays queued with no task.', $job->getJobId()), [
                'jobId' => $job->getJobId(),
                'orgId' => $job->getOrgId(),
                'exceptionClass' => $e::class,
            ]);
        }
    }
}
