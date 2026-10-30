<?php

namespace Siren\Jobs\Service\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Jobs\Core\Datastores\Job\Interfaces\JobDatastore;
use Siren\Jobs\Core\Interfaces\JobContext;
use Siren\Jobs\Core\Models\Job;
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

    public function __construct(protected JobDatastore $datastore)
    {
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
     *
     * @throws DatastoreErrorException
     */
    public function enqueue(
        string $type,
        array $payload,
        ?string $subtype = null,
        array $progress = [],
        ?string $idempotencyKey = null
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
     * @return Job|null The job to dispatch, or null when the key's work is already queued or done.
     *
     * @throws DatastoreErrorException
     */
    public function enqueueOnce(
        string $idempotencyKey,
        string $type,
        array $payload,
        ?string $subtype = null,
        array $progress = []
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
                    'nextAttemptDate' => null,
                ]);
            } catch (RecordNotFoundException $e) {
                throw new DatastoreErrorException('The failed job to reopen is gone.', 0, $e);
            }
        }

        try {
            return $this->enqueue($type, $payload, $subtype, $progress, $key);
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
        return $this->update($job, [
            'totalItems' => (int) ($progress[JobContext::KEY_TOTAL] ?? 0),
            'processedItems' => (int) ($progress[JobContext::KEY_PROCESSED] ?? 0),
            'failedItems' => (int) ($progress[JobContext::KEY_FAILED] ?? 0),
            'progress' => $this->encode($progress),
        ]);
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
        return $this->update($job, ['result' => $this->encode($result)]);
    }

    /**
     * Re-dispatch the same job with a new payload. Status drops back to
     * queued so the task handler on the next pass re-marks it running.
     *
     * @param array<string, mixed> $nextPayload
     * @throws DatastoreErrorException
     * @throws RecordNotFoundException
     */
    public function reenqueue(Job $job, array $nextPayload): Job
    {
        return $this->update($job, [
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
        return $this->update($job, [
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

        return $this->update($job, $changes);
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
        return $this->update($job, [
            'status' => Job::STATUS_QUEUED,
            'attempts' => $attempts,
            'errorMessage' => $errorMessage,
            'nextAttemptDate' => (new \DateTime('+' . max(1, $delaySeconds) . ' seconds'))->format('Y-m-d H:i:s'),
        ]);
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
