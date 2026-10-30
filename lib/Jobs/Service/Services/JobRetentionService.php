<?php

namespace Siren\Jobs\Service\Services;

use DateTimeImmutable;
use DateTimeInterface;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Jobs\Core\Datastores\Job\Interfaces\JobDatastore;
use Siren\Jobs\Core\Models\Job;
use Siren\Jobs\Core\Models\JobRetention;
use Siren\Jobs\Service\Executors\SendEmailJobExecutor;

/**
 * Removes the current tenant's old finished jobs, under {@see JobRetention}.
 *
 * Every queued email adds a job that names its recipient, so without this the
 * jobs table grows for good and keeps addresses long after they are needed.
 * A sweep clears sent email jobs first, then deletes complete and failed jobs
 * past their keep. Jobs that are queued, running or waiting to retry are never
 * touched.
 *
 * A cleared email job keeps its key as a hash ({@see JobService::hashedKey()}),
 * so queuing the same email again finds it and sends nothing, without the key
 * naming the recipient. Once the job itself is deleted, the key goes with it.
 *
 * Each step handles at most {@see MAX_PER_STEP} jobs per sweep, so a large
 * backlog is worked off over several sweeps.
 */
class JobRetentionService
{
    /** The most jobs one step of a sweep handles. */
    public const MAX_PER_STEP = 2000;

    /** How many jobs are read at a time. */
    private const BATCH = 200;

    public function __construct(protected JobDatastore $jobs)
    {
    }

    /**
     * @return array{cleared: int, deleted: int} How many email jobs were cleared, and how many jobs were deleted.
     * @throws DatastoreErrorException
     */
    public function sweep(?DateTimeInterface $now = null): array
    {
        $now = DateTimeImmutable::createFromInterface($now ?? new DateTimeImmutable());

        $cleared = $this->clearSentEmails($this->before($now, JobRetention::EMAIL_PAYLOAD_DAYS));
        $deleted = $this->deleteFinished(Job::STATUS_COMPLETE, $this->before($now, JobRetention::COMPLETE_DAYS))
            + $this->deleteFinished(Job::STATUS_FAILED, $this->before($now, JobRetention::FAILED_DAYS));

        return ['cleared' => $cleared, 'deleted' => $deleted];
    }

    /**
     * @throws DatastoreErrorException
     */
    protected function clearSentEmails(string $before): int
    {
        $cleared = 0;
        $afterId = 0;

        while ($cleared < self::MAX_PER_STEP) {
            $jobs = $this->finished(Job::STATUS_COMPLETE, $before, $afterId, [
                ['column' => 'type', 'operator' => '=', 'value' => SendEmailJobExecutor::TYPE],
            ]);

            foreach ($jobs as $job) {
                $afterId = $job->getId();

                if ($job->getPayload() === [] && $job->getErrorMessage() === null && !$this->keyNamesSomeone($job->getIdempotencyKey())) {
                    continue;
                }

                $changes = ['payload' => '{}', 'errorMessage' => null];
                $key = $job->getIdempotencyKey();

                if ($key !== null) {
                    $changes['idempotencyKey'] = JobService::hashedKey($key);
                }

                try {
                    $this->jobs->update($job->getId(), $changes);
                    $cleared++;
                } catch (RecordNotFoundException $e) {
                    // Deleted since it was read.
                }
            }

            if (count($jobs) < self::BATCH) {
                break;
            }
        }

        return $cleared;
    }

    /**
     * @throws DatastoreErrorException
     */
    protected function deleteFinished(string $status, string $before): int
    {
        $deleted = 0;
        $afterId = 0;

        while ($deleted < self::MAX_PER_STEP) {
            $jobs = $this->finished($status, $before, $afterId);

            foreach ($jobs as $job) {
                $afterId = $job->getId();
                $this->jobs->delete($job->getId());
                $deleted++;
            }

            if (count($jobs) < self::BATCH) {
                break;
            }
        }

        return $deleted;
    }

    /**
     * The next batch of jobs in a status that finished before a time, in id order.
     *
     * @param list<array{column: string, operator: string, value: mixed}> $more
     * @return list<Job>
     * @throws DatastoreErrorException
     */
    protected function finished(string $status, string $before, int $afterId, array $more = []): array
    {
        $jobs = $this->jobs->andWhere([
            ['column' => 'status', 'operator' => '=', 'value' => $status],
            ['column' => 'completedDate', 'operator' => '<', 'value' => $before],
            ['column' => 'id', 'operator' => '>', 'value' => $afterId],
            ...$more,
        ], self::BATCH, null, 'id', 'ASC');

        return array_values(array_filter($jobs, fn ($job) => $job instanceof Job));
    }

    /**
     * Whether a key is still stored as given, and so may name its recipient.
     */
    protected function keyNamesSomeone(?string $key): bool
    {
        return $key !== null && !str_starts_with($key, JobService::HASHED_KEY_PREFIX);
    }

    protected function before(DateTimeImmutable $now, int $days): string
    {
        return $now->modify('-' . $days . ' days')->format('Y-m-d H:i:s');
    }
}
