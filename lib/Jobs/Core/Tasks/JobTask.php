<?php

namespace Siren\Jobs\Core\Tasks;

use Siren\Vendor\PHPNomad\Tasks\Exceptions\TaskCreateFailedException;
use Siren\Vendor\PHPNomad\Tasks\Interfaces\IsIdempotent;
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
 *
 * IDEMPOTENCY: the durable queue is at-least-once — a worker that dies after an
 * executor runs but before the completion write lands leaves the row to be
 * re-claimed and re-run. Each JobTask carries a per-DISPATCH nonce
 * ({@see $dispatchId}); the idempotency key is jobId + nonce. The nonce is fresh
 * on every dispatch, so each phase of a multi-phase job (every continueAs
 * re-dispatch) is its own key and never blocks the next phase — a per-JOB key
 * would, because the strategy skips already-done keys at dispatch AND at run. A
 * re-claim of the SAME dispatch restores the stored nonce via fromPayload, so it
 * shares the original's key and the idempotency store suppresses the replay once
 * the first run completed. (Executors must still be idempotent for the narrower
 * window where a worker dies mid-execute, before the run is marked done — the
 * same at-least-once contract every job already runs under on Action Scheduler.)
 */
final class JobTask implements Task, IsIdempotent
{
    /**
     * How long a completed dispatch's key suppresses replays — comfortably
     * longer than any lease/retry window a re-delivery could arrive within.
     */
    private const IDEMPOTENCY_TTL_SECONDS = 604800; // 7 days

    /** A per-dispatch nonce: unique across dispatches, stable across re-claims. */
    public readonly string $dispatchId;

    public function __construct(public readonly string $jobId, ?string $dispatchId = null)
    {
        $this->dispatchId = ($dispatchId !== null && $dispatchId !== '')
            ? $dispatchId
            : bin2hex(random_bytes(8));
    }

    public static function getId(): string
    {
        return 'siren_job';
    }

    /** @return array{jobId: string, dispatchId: string} */
    public function toPayload(): array
    {
        return ['jobId' => $this->jobId, 'dispatchId' => $this->dispatchId];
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

        // Rows enqueued before dispatchId existed carry no nonce; a fresh one is
        // minted so recovery still works — it just can't dedupe against a
        // delivery that predated the field.
        $dispatchId = $payload['dispatchId'] ?? null;

        return new static($jobId, is_string($dispatchId) ? $dispatchId : null);
    }

    public function idempotencyKey(): string
    {
        return 'siren_job:' . $this->jobId . ':' . $this->dispatchId;
    }

    public function idempotencyTtlSeconds(): int
    {
        return self::IDEMPOTENCY_TTL_SECONDS;
    }
}
