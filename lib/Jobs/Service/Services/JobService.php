<?php

namespace Siren\Jobs\Service\Services;

use DateTimeInterface;
use DateTimeImmutable;
use DateTimeZone;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Tasks\Exceptions\TaskDispatchFailedException;
use Siren\Core\Interfaces\DelayedTaskStrategy;
use Siren\Jobs\Core\Datastores\Job\Interfaces\JobDatastore;
use Siren\Jobs\Core\Exceptions\ClaimLostException;
use Siren\Jobs\Core\Interfaces\JobClock;
use Siren\Jobs\Core\Interfaces\JobContext;
use Siren\Jobs\Core\Models\Job;
use Siren\Jobs\Core\Tasks\JobTask;
use Siren\Jobs\Service\Datastores\Job\JobsTable;

/**
 * Lifecycle service around the jobs datastore. REST controllers call
 * enqueue() to kick off a new job; the framework task handler calls
 * markRunning / flushProgress / markComplete / markFailed / reenqueue
 * as it drives execution.
 *
 * All writes go through this service so status transitions and JSON
 * encoding live in one place — individual executors don't touch the
 * datastore.
 */
class JobService
{
    /** What a key stored as its hash starts with. */
    public const HASHED_KEY_PREFIX = 'sha256:';

    /**
     * How long a claim holds a job, which is longer than the task runner's
     * stale timeout (600 seconds), so a task the queue redelivers because its
     * worker looks dead still finds the claim live. Whatever the job does
     * renews it ({@see renewClaim()}).
     */
    public const CLAIM_LEASE_SECONDS = 1800;

    /** The format the table stores a time in, in UTC. */
    private const STORED_TIME = 'Y-m-d H:i:s';

    public function __construct(
        protected JobDatastore $datastore,
        protected DelayedTaskStrategy $delayed,
        protected JobClock $clock
    ) {
    }

    /**
     * A key as its hash, which names the same work without naming anyone.
     *
     * A key longer than the column is always stored this way. A sent email's
     * key is changed to it when the job is cleared
     * ({@see JobRetentionService}), and a lookup matches either form.
     */
    public static function hashedKey(string $idempotencyKey): string
    {
        if (str_starts_with($idempotencyKey, self::HASHED_KEY_PREFIX)) {
            return $idempotencyKey;
        }

        return self::HASHED_KEY_PREFIX . hash('sha256', $idempotencyKey);
    }

    /**
     * Create a queued job for the given type. Subtype is an optional
     * secondary discriminator — used by repairs to store the repair id,
     * left null for recipe imports and other single-executor types.
     *
     * The initial progress map is the single source of truth for
     * progress state on the new job; `total` / `processed` / `failed`
     * keys get extracted into the first-class counter columns so the
     * list screen can render headline counts without parsing JSON.
     *
     * @param array<string, mixed> $payload   Executor input.
     * @param array<string, mixed> $progress  Initial progress map.
     * @param DateTimeInterface|null $firstRunAt When the job first runs. It is stored as the job's next attempt, in UTC, and the job stays queued until then.
     *
     * @throws DatastoreErrorException
     */
    public function enqueue(
        string $type,
        array $payload,
        ?string $subtype = null,
        array $progress = [],
        ?string $idempotencyKey = null,
        ?DateTimeInterface $firstRunAt = null
    ): Job {
        $jobId = $this->generateJobId();
        $attributes = [
            'jobId' => $jobId,
            'type' => $type,
            'subtype' => $subtype,
            'status' => Job::STATUS_QUEUED,
            'totalItems' => (int) ($progress[JobContext::KEY_TOTAL] ?? 0),
            'processedItems' => (int) ($progress[JobContext::KEY_PROCESSED] ?? 0),
            'failedItems' => (int) ($progress[JobContext::KEY_FAILED] ?? 0),
            'payload' => $this->encode($payload),
            'progress' => $this->encode($progress),
            'result' => '{}',
        ];

        if ($idempotencyKey !== null) {
            $attributes['idempotencyKey'] = $this->storedKey($idempotencyKey);
        }

        if ($firstRunAt !== null) {
            $attributes['nextAttemptDate'] = $this->storedTime($firstRunAt);
        }

        /** @var Job $job */
        $job = $this->datastore->create($attributes);
        return $job;
    }

    /**
     * Create a queued job for the given type once per caller-built key.
     *
     * The key names one piece of work, such as one email to one person
     * (`collaborator-approval:12:ana@example.com`). When it already names a
     * queued, running or complete job, nothing is created and null comes
     * back, so the caller dispatches nothing. When it names a job that
     * failed, that job is opened again with the new payload and a fresh
     * count of tries, and comes back for the caller to dispatch. Otherwise
     * a new job is created.
     *
     * The key is unique per org in the table, so two requests that race to
     * enqueue it cannot both create a job. The one that loses gets null on
     * a platform where it can read the winner. Inside a unit of work on
     * Siren Cloud the failed insert fails the unit instead, which undoes
     * the losing request.
     *
     * @param array<string, mixed> $payload   Executor input.
     * @param array<string, mixed> $progress  Initial progress map.
     * @param DateTimeInterface|null $firstRunAt When the job first runs, or runs again if it is opened again. Dispatching its task after that wait is the caller's to do.
     * @return Job|null The job to dispatch, or null when the key's work is already queued or done.
     *
     * @throws DatastoreErrorException
     */
    public function enqueueOnce(
        string $idempotencyKey,
        string $type,
        array $payload,
        ?string $subtype = null,
        array $progress = [],
        ?DateTimeInterface $firstRunAt = null
    ): ?Job {
        $key = $this->storedKey($idempotencyKey);
        $existing = $this->findByIdempotencyKey($key);

        if ($existing !== null) {
            if ($existing->getStatus() !== Job::STATUS_FAILED) {
                return null;
            }

            try {
                return $this->update($existing, [
                    'status' => Job::STATUS_QUEUED,
                    'payload' => $this->encode($payload),
                    'errorMessage' => null,
                    'completedDate' => null,
                    'attempts' => 0,
                    'nextAttemptDate' => $firstRunAt === null ? null : $this->storedTime($firstRunAt),
                ]);
            } catch (RecordNotFoundException $e) {
                throw new DatastoreErrorException('The failed job to reopen is gone.', 0, $e); /* phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the message is escaped. The rest is a previous exception, a code or context data, never echoed as HTML. */
            }
        }

        try {
            return $this->enqueue($type, $payload, $subtype, $progress, $key, $firstRunAt);
        } catch (DatastoreErrorException $e) {
            // Another request created the key's job between the read and
            // the insert. Its job stands for this one.
            if ($this->findByIdempotencyKey($key) !== null) {
                return null;
            }

            throw $e;
        }
    }

    /**
     * The job the current tenant holds under the given key, if any, whether
     * the key is stored as given or as its hash.
     *
     * @throws DatastoreErrorException
     */
    public function findByIdempotencyKey(string $idempotencyKey): ?Job
    {
        $results = $this->datastore->andWhere([
            ['column' => 'idempotencyKey', 'operator' => 'IN', 'value' => array_values(array_unique([
                $this->storedKey($idempotencyKey),
                self::hashedKey($idempotencyKey),
            ]))],
        ], 1);

        /** @var Job|null $job */
        $job = $results[0] ?? null;

        return $job;
    }

    /**
     * Lets a caller start a distinct lifecycle after a keyed job is terminal.
     *
     * @throws DatastoreErrorException
     * @throws \LogicException When the job is not terminal.
     * @throws RecordNotFoundException
     */
    public function releaseIdempotencyKey(Job $job): Job
    {
        if (!$job->isTerminal()) {
            throw new \LogicException('Only a terminal job can release its idempotency key.');
        }

        return $this->update($job, ['idempotencyKey' => null]);
    }

    /**
     * Returns true when the current tenant already has a queued or
     * running job matching type (and, optionally, subtype). Scoped to
     * the caller's tenant via {@see JobDatastore}'s tenant filter.
     * Callers use this to gate re-enqueue of "at-most-one-in-flight"
     * jobs like debug repairs; the UI uses it to disable start buttons.
     *
     * @throws DatastoreErrorException
     */
    public function hasLiveJobOfType(string $type, ?string $subtype = null): bool
    {
        $conditions = [
            ['column' => 'type', 'operator' => '=', 'value' => $type],
            ['column' => 'status', 'operator' => 'IN', 'value' => [Job::STATUS_QUEUED, Job::STATUS_RUNNING]],
        ];
        if ($subtype !== null) {
            $conditions[] = ['column' => 'subtype', 'operator' => '=', 'value' => $subtype];
        }
        return $this->datastore->countAndWhere($conditions) > 0;
    }

    /**
     * @throws RecordNotFoundException
     * @throws DatastoreErrorException
     */
    public function getByJobId(string $jobId): Job
    {
        $results = $this->datastore->andWhere([
            ['column' => 'jobId', 'operator' => '=', 'value' => $jobId],
        ], 1);
        if (!isset($results[0])) {
            throw new RecordNotFoundException('Job not found.');
        }
        /** @var Job $job */
        $job = $results[0];
        return $job;
    }

    /**
     * List recent jobs for the current tenant, newest first. Optionally
     * filtered by type (the Import tab shows recipe_import, Utilities shows
     * repair) and status.
     *
     * @param array<int, string> $statuses
     * @return list<Job>
     * @throws DatastoreErrorException
     */
    public function listRecent(?string $type = null, array $statuses = [], int $limit = 25): array
    {
        $conditions = [];
        if ($type !== null) {
            $conditions[] = ['column' => 'type', 'operator' => '=', 'value' => $type];
        }
        if ($statuses !== []) {
            $conditions[] = ['column' => 'status', 'operator' => 'IN', 'value' => $statuses];
        }
        $results = $this->datastore->andWhere(
            $conditions,
            $limit > 0 ? $limit : null,
            null,
            'id',
            'DESC'
        );
        /** @var list<Job> $jobs */
        $jobs = array_values($results);
        return $jobs;
    }

    /**
     * @throws DatastoreErrorException
     * @throws RecordNotFoundException
     */
    public function markRunning(Job $job): Job
    {
        return $this->update($job, ['status' => Job::STATUS_RUNNING]);
    }

    /**
     * Claims a job for one run, as a lease that lasts {@see CLAIM_LEASE_SECONDS}
     * and that the job's progress writes renew. It takes a queued job that is
     * due, or a running job whose lease has passed, which is a job whose worker
     * died. A job that has finished, a running job inside its lease and a
     * queued job whose next attempt is still ahead answer null, and the caller
     * drops its task.
     *
     * The change is one conditional update, so of two tasks that reach the
     * same job only one changes it. The database layer reports no row count,
     * so each claim writes its own mark and the claim that reads its mark
     * back has won. The error message is never touched.
     *
     * A takeover counts a try, because the worker it replaces stopped before it
     * finished. The task handler fails a job whose tries are spent
     * ({@see \Siren\Jobs\Service\Handlers\JobTaskHandler}), so a job that
     * kills its worker on every run is not taken over for ever.
     *
     * @return Job|null The job, running, or null when it was not claimed.
     * @throws DatastoreErrorException
     */
    public function claim(Job $job): ?Job
    {
        $now = DateTimeImmutable::createFromInterface($this->clock->now());
        $heldUntil = null;
        $attempts = null;

        if ($job->getStatus() === Job::STATUS_QUEUED) {
            $notBefore = $job->getNextAttemptDate();

            if ($notBefore !== null && $notBefore > $now) {
                return null;
            }
        } elseif ($job->getStatus() === Job::STATUS_RUNNING) {
            $lease = $job->getClaimedUntil();

            // A running job with no lease has none to take over, since the
            // update can only match a lease it has read.
            if ($lease === null || $lease > $now) {
                return null;
            }

            $heldUntil = $this->storedTime($lease);
            // The worker that held this job stopped before it finished, which is a try that ended without a result.
            $attempts = $job->getAttempts() + 1;
        } else {
            return null;
        }

        $mark = 'claim:' . bin2hex(random_bytes(8));

        $this->datastore->claim($job->getId(), $job->getStatus(), $heldUntil, $mark, $this->leaseEnd(), $attempts);

        try {
            /** @var Job $fresh */
            $fresh = $this->datastore->find($job->getId());
        } catch (RecordNotFoundException $e) {
            // The job was deleted after the task read it, such as a waiting
            // email removed with its erased collaborator. Nothing is left to run.
            return null;
        }

        if ($fresh->getClaimMark() !== $mark) {
            return null;
        }

        // The job was held or set to retry after this task read it, and the
        // update still matched. Its own task runs it when it is due.
        $notBefore = $fresh->getNextAttemptDate();

        if ($notBefore !== null && $notBefore > $now) {
            $this->datastore->update($fresh->getId(), ['status' => Job::STATUS_QUEUED, 'claimedUntil' => null, 'claimMark' => null]);

            return null;
        }

        return $fresh;
    }

    /**
     * Renews a running job's claim for a full lease when less than half of
     * it is left, and answers the job as it is stored then. A job that holds
     * no claim, or that has plenty of lease left, comes back as it was and
     * costs no write. The job context calls it whenever the executor processes
     * an item or reports progress.
     *
     * @throws DatastoreErrorException
     * @throws RecordNotFoundException
     */
    public function renewClaim(Job $job): Job
    {
        $renewal = $this->renewal($job);

        return $renewal === [] ? $job : $this->updateOwn($job, $renewal);
    }

    /**
     * Flush the given progress map to the datastore. The map is the
     * single source of truth: `total` / `processed` / `failed` keys
     * get extracted into the first-class counter columns, and the
     * entire map lands in the progress JSON for per-type detail views
     * (e.g. recipe-import stanza breakdowns).
     *
     * @param array<string, mixed> $progress
     * @throws DatastoreErrorException
     * @throws RecordNotFoundException
     */
    public function flushProgress(Job $job, array $progress): Job
    {
        return $this->updateOwn($job, [
            'totalItems' => (int) ($progress[JobContext::KEY_TOTAL] ?? 0),
            'processedItems' => (int) ($progress[JobContext::KEY_PROCESSED] ?? 0),
            'failedItems' => (int) ($progress[JobContext::KEY_FAILED] ?? 0),
            'progress' => $this->encode($progress),
        ] + $this->renewal($job));
    }

    /**
     * Overwrite Job::result with the given map. No deep-merge — callers
     * (JobContext::mergeResult) compose the final shape in memory and
     * the service just persists what it's handed.
     *
     * @param array<string, mixed> $result
     * @throws DatastoreErrorException
     * @throws RecordNotFoundException
     */
    public function saveResult(Job $job, array $result): Job
    {
        return $this->updateOwn($job, ['result' => $this->encode($result)] + $this->renewal($job));
    }

    /**
     * Re-dispatch the same job with a new payload. Status drops back to
     * queued so the task handler on the next pass re-marks it running.
     *
     * A {@see ClaimLostException} can follow a write that landed, when another
     * worker claims the job before the read-back, and that worker then runs it.
     *
     * @param array<string, mixed> $nextPayload
     * @throws DatastoreErrorException
     * @throws RecordNotFoundException
     */
    public function reenqueue(Job $job, array $nextPayload): Job
    {
        return $this->updateOwn($job, [
            'status' => Job::STATUS_QUEUED,
            'payload' => $this->encode($nextPayload),
        ]);
    }

    /**
     * Opens a failed job again with a new payload, so it runs on from where
     * it stopped rather than starting over as a new job. The error and the
     * completion time go, and the job is queued. Dispatching its next
     * {@see \Siren\Jobs\Core\Tasks\JobTask} is the caller's to do.
     *
     * @param array<string, mixed> $payload
     * @throws DatastoreErrorException
     * @throws RecordNotFoundException
     */
    public function reopen(Job $job, array $payload): Job
    {
        return $this->update($job, [
            'status' => Job::STATUS_QUEUED,
            'payload' => $this->encode($payload),
            'errorMessage' => null,
            'completedDate' => null,
        ]);
    }

    /**
     * @throws DatastoreErrorException
     * @throws RecordNotFoundException
     */
    public function markComplete(Job $job): Job
    {
        return $this->updateOwn($job, [
            'status' => Job::STATUS_COMPLETE,
            'completedDate' => (new \DateTime())->format('Y-m-d H:i:s'),
        ]);
    }

    /**
     * @param int|null $attempts The failed tries so far, when the job counts them.
     * @throws DatastoreErrorException
     * @throws RecordNotFoundException
     */
    public function markFailed(Job $job, string $errorMessage, ?int $attempts = null): Job
    {
        $changes = [
            'status' => Job::STATUS_FAILED,
            'errorMessage' => $errorMessage,
            'completedDate' => (new \DateTime())->format('Y-m-d H:i:s'),
        ];

        // Only a retrying job writes the retry columns, so every other job
        // keeps working on a table from before them until its upgrade runs.
        if ($attempts !== null) {
            $changes['attempts'] = $attempts;
            $changes['nextAttemptDate'] = null;
        }

        return $this->updateOwn($job, $changes);
    }

    /**
     * Puts a job back in the queue to be tried again after a failure that
     * may clear. The error stays on the job while it waits, so a list screen
     * shows why it is waiting. Dispatching its next
     * {@see \Siren\Jobs\Core\Tasks\JobTask} after the delay is the
     * caller's to do.
     *
     * @param int $attempts The failed tries so far, this one included.
     * @throws DatastoreErrorException
     * @throws RecordNotFoundException
     */
    public function scheduleRetry(Job $job, int $attempts, string $errorMessage, int $delaySeconds): Job
    {
        return $this->updateOwn($job, [
            'status' => Job::STATUS_QUEUED,
            'attempts' => $attempts,
            'errorMessage' => $errorMessage,
            'nextAttemptDate' => $this->storedTime(DateTimeImmutable::createFromInterface($this->clock->now())->modify('+' . max(1, $delaySeconds) . ' seconds')),
        ]);
    }

    /**
     * Puts a running job back in the queue to run again at a later time,
     * without counting a try, and holds its next
     * {@see JobTask} until then. It is how an executor says "not yet".
     *
     * @throws TaskDispatchFailedException When no queue can hold the task. The job is queued with its new time, and the task handler fails it with the refusal.
     * @throws DatastoreErrorException
     * @throws RecordNotFoundException
     */
    public function holdUntil(Job $job, DateTimeInterface $until): Job
    {
        $job = $this->updateOwn($job, [
            'status' => Job::STATUS_QUEUED,
            'nextAttemptDate' => $this->storedTime($until),
        ]);

        $wait = $until->getTimestamp() - $this->clock->now()->getTimestamp();
        $this->delayed->dispatchAfter(new JobTask($job->getJobId()), max(1, $wait));

        return $job;
    }

    /**
     * Ends a queued job's wait, so a task dispatched for it now runs it.
     * {@see \Siren\Jobs\Service\Handlers\JobTaskHandler} leaves a job alone
     * until its next attempt is due, which is right for a task that comes
     * early and wrong for a caller that releases the job on purpose, such as
     * one that learns what the job was waiting for. Tries already counted stay.
     *
     * @throws DatastoreErrorException
     * @throws RecordNotFoundException
     */
    public function releaseWait(Job $job): Job
    {
        return $this->update($job, ['nextAttemptDate' => null]);
    }

    /**
     * The current tenant's queued jobs of a type whose subtype starts with a
     * prefix and whose payload holds the given text, oldest first.
     *
     * The payload is JSON text, so the match is a coarse first cut that a
     * caller refines by reading the payload. It is how a feature finds the
     * waiting jobs that name one person, such as the ones to remove when the
     * person is erased.
     *
     * @return list<Job>
     * @throws DatastoreErrorException
     */
    public function findQueued(string $type, string $subtypePrefix, string $payloadHas, int $limit = 200, int $offset = 0): array
    {
        $jobs = $this->datastore->andWhere([
            ['column' => 'type', 'operator' => '=', 'value' => $type],
            ['column' => 'status', 'operator' => '=', 'value' => Job::STATUS_QUEUED],
            ['column' => 'subtype', 'operator' => 'LIKE', 'value' => $this->escapedLike($subtypePrefix) . '%'],
            ['column' => 'payload', 'operator' => 'LIKE', 'value' => '%' . $this->escapedLike($payloadHas) . '%'],
        ], max(1, $limit), $offset > 0 ? $offset : null, 'id', 'ASC');

        /** @var list<Job> $found */
        $found = array_values($jobs);

        return $found;
    }

    /**
     * The current tenant's finished jobs (complete or failed) of a type whose
     * subtype starts with a prefix and whose payload holds the given text,
     * oldest first. The match is a coarse first cut, as in {@see findQueued()}.
     * It is how a feature finds the finished jobs that still name a person.
     *
     * @return list<Job>
     * @throws DatastoreErrorException
     */
    public function findFinished(string $type, string $subtypePrefix, string $payloadHas, int $limit = 200, int $offset = 0): array
    {
        $jobs = $this->datastore->andWhere([
            ['column' => 'type', 'operator' => '=', 'value' => $type],
            ['column' => 'status', 'operator' => 'IN', 'value' => [Job::STATUS_COMPLETE, Job::STATUS_FAILED]],
            ['column' => 'subtype', 'operator' => 'LIKE', 'value' => $this->escapedLike($subtypePrefix) . '%'],
            ['column' => 'payload', 'operator' => 'LIKE', 'value' => '%' . $this->escapedLike($payloadHas) . '%'],
        ], max(1, $limit), $offset > 0 ? $offset : null, 'id', 'ASC');

        /** @var list<Job> $found */
        $found = array_values($jobs);

        return $found;
    }

    /**
     * Takes the recipient's address out of an email job and keeps the rest of
     * the row: the payload's `recipient` is emptied, and the key, which can
     * name the address, is stored as its hash.
     *
     * @throws DatastoreErrorException
     * @throws RecordNotFoundException
     */
    public function eraseRecipient(Job $job): Job
    {
        $payload = $job->getPayload();
        $payload['recipient'] = '';
        $changes = ['payload' => $this->encode($payload)];
        $key = $job->getIdempotencyKey();

        if ($key !== null) {
            $changes['idempotencyKey'] = self::hashedKey($key);
        }

        return $this->update($job, $changes);
    }

    /**
     * Deletes a job and everything it holds, such as the address of the
     * person an email was queued for.
     *
     * @throws DatastoreErrorException
     */
    public function delete(Job $job): void
    {
        $this->datastore->delete($job->getId());
    }

    /**
     * How many of the current tenant's jobs of a type are queued, for each
     * of the subtypes, in one read. A subtype with none reads zero, and a
     * subtype nobody asked for is left out.
     *
     * @param list<string> $subtypes
     * @return array<string, int>
     * @throws DatastoreErrorException
     */
    public function countQueued(string $type, array $subtypes): array
    {
        if ($subtypes === []) {
            return [];
        }

        $counts = $this->datastore->countByStatusAndSubtype($type, Job::STATUS_QUEUED, $subtypes);
        $result = [];
        foreach ($subtypes as $subtype) {
            $result[$subtype] = $counts[$subtype] ?? 0;
        }

        return $result;
    }

    /**
     * @param array<string, mixed> $changes
     * @throws DatastoreErrorException
     * @throws RecordNotFoundException
     */
    protected function update(Job $job, array $changes): Job
    {
        $this->datastore->update($job->getId(), $changes);
        /** @var Job $fresh */
        $fresh = $this->datastore->find($job->getId());
        return $fresh;
    }

    /**
     * Writes a run's own change to a job. A job the run claimed carries the
     * claim mark, and the write matches only while the row still holds it. If
     * the row holds another mark, another worker took the job over and the write
     * changed nothing, so the run stops with a {@see ClaimLostException}. A job
     * with no mark was never claimed, so nobody owns it and the write is plain.
     *
     * The read-back cannot tell a write that landed just before a takeover from
     * one that matched nothing, and it does not need to, since either way the
     * run no longer owns the job.
     *
     * @param array<string, mixed> $changes
     * @throws ClaimLostException
     * @throws DatastoreErrorException
     * @throws RecordNotFoundException
     */
    protected function updateOwn(Job $job, array $changes): Job
    {
        $mark = $job->getClaimMark();

        if ($mark === null) {
            return $this->update($job, $changes);
        }

        $this->datastore->updateClaimed($job->getId(), $mark, $changes);
        /** @var Job $fresh */
        $fresh = $this->datastore->find($job->getId());

        if ($fresh->getClaimMark() !== $mark) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the job id is Siren's own key, and the job task handler catches and logs the exception, never echoing it.
            throw new ClaimLostException($job->getJobId());
        }

        return $fresh;
    }

    /** The text with LIKE's wildcards escaped, so it matches itself. */
    protected function escapedLike(string $text): string
    {
        return addcslashes($text, '\\%_');
    }

    /** When a claim written now ends, as the table stores it. */
    protected function leaseEnd(): string
    {
        return $this->storedTime(DateTimeImmutable::createFromInterface($this->clock->now())->modify('+' . self::CLAIM_LEASE_SECONDS . ' seconds'));
    }

    /**
     * The change that renews a running job's claim, so a job that is still
     * working is not taken over. It is written only when less than half the
     * lease is left, so a job that works without pause costs one write per
     * half lease at most. A job with no claim changes nothing.
     *
     * @return array<string, string>
     */
    protected function renewal(Job $job): array
    {
        $until = $job->getClaimedUntil();

        if ($job->getStatus() !== Job::STATUS_RUNNING || $until === null) {
            return [];
        }

        $left = $until->getTimestamp() - $this->clock->now()->getTimestamp();

        return $left < self::CLAIM_LEASE_SECONDS / 2 ? ['claimedUntil' => $this->leaseEnd()] : [];
    }

    protected function storedTime(DateTimeInterface $time): string
    {
        return DateTimeImmutable::createFromInterface($time)->setTimezone(new DateTimeZone('UTC'))->format(self::STORED_TIME);
    }

    /** @param array<mixed> $data */
    protected function encode(array $data): string
    {
        return json_encode($data, JSON_THROW_ON_ERROR);
    }

    /**
     * The key as the column stores it. A key longer than the column is
     * stored as its hash, which names the same work just as well.
     */
    protected function storedKey(string $idempotencyKey): string
    {
        if (strlen($idempotencyKey) <= JobsTable::IDEMPOTENCY_KEY_LENGTH) {
            return $idempotencyKey;
        }

        return self::hashedKey($idempotencyKey);
    }

    protected function generateJobId(): string
    {
        return bin2hex(random_bytes(16));
    }
}
