<?php

namespace Siren\Jobs\Service\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Jobs\Core\Datastores\Job\Interfaces\JobDatastore;
use Siren\Jobs\Core\Interfaces\JobContext;
use Siren\Jobs\Core\Models\Job;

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
    public function __construct(protected JobDatastore $datastore)
    {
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
        array $progress = []
    ): Job {
        $jobId = $this->generateJobId();
        /** @var Job $job */
        $job = $this->datastore->create([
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
        ]);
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
     * @throws DatastoreErrorException
     * @throws RecordNotFoundException
     */
    public function markFailed(Job $job, string $errorMessage): Job
    {
        return $this->update($job, [
            'status' => Job::STATUS_FAILED,
            'errorMessage' => $errorMessage,
            'completedDate' => (new \DateTime())->format('Y-m-d H:i:s'),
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

    protected function generateJobId(): string
    {
        return bin2hex(random_bytes(16));
    }
}
