<?php

namespace Siren\Jobs\Core\Tasks;

use Siren\Vendor\PHPNomad\Tasks\Exceptions\TaskCreateFailedException;
use Siren\Vendor\PHPNomad\Tasks\Interfaces\Task;

/**
 * The single task type that drives every {@see \Siren\Jobs\Core\Interfaces\JobExecutor}.
 *
 * Replaces per-domain task classes (RecipeImportTask, etc.). The
 * payload carries just the public jobId; the task handler reads the
 * row from the datastore to recover type, payload, and phase state.
 *
 * Re-enqueues happen at the framework level: when an executor calls
 * {@see \Siren\Jobs\Core\Interfaces\JobContext::continueAs()}, the task
 * handler persists the new payload onto the job row and dispatches
 * another JobTask with the same jobId.
 */
final class JobTask implements Task
{
    public function __construct(public readonly string $jobId)
    {
    }

    public static function getId(): string
    {
        return 'siren_job';
    }

    /** @return array{jobId: string} */
    public function toPayload(): array
    {
        return ['jobId' => $this->jobId];
    }

    /**
     * @param array<mixed> $payload
     * @throws TaskCreateFailedException
     */
    public static function fromPayload(array $payload): static
    {
        $jobId = $payload['jobId'] ?? null;
        if (!is_string($jobId) || $jobId === '') {
            throw new TaskCreateFailedException('JobTask payload missing jobId.');
        }
        return new static($jobId);
    }
}
