<?php

namespace Siren\Jobs\Core\Models;

use DateTime;
use Siren\Vendor\PHPNomad\Database\Traits\WithCreatedDate;
use Siren\Vendor\PHPNomad\Database\Traits\WithModifiedDate;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\HasSingleIntIdentity;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithSingleIntIdentity;

/**
 * A single background-job execution instance.
 *
 * Jobs are the unified lifecycle primitive for any long-running
 * Siren operation — recipe imports, debug repairs, scheduled
 * telemetry, data migrations, analytics recalculations. Each row
 * represents one attempt from enqueue to terminal state, driven by a
 * {@see \Siren\Jobs\Core\Interfaces\JobExecutor} matched on {@see getType()}.
 *
 * Lifecycle: queued → running → complete | failed. A job whose executor
 * retries ({@see \Siren\Jobs\Core\Interfaces\RetriesFailedJobs}) goes
 * back to queued after a failure that may clear, with `attempts` counting
 * the failed tries and `nextAttemptDate` saying when the next one is due.
 *
 * A running job is claimed until `claimedUntil`, which its progress writes
 * renew. A job whose claim has passed is taken over by the next task that
 * reaches it.
 *
 * `idempotencyKey` is an optional caller-built key. Enqueuing a key that
 * already names a live or complete job returns that job instead of a new
 * one, so the same piece of work is queued once. A workflow can release a
 * terminal job's key when a later request is a distinct lifecycle.
 *
 * `payload` is the executor's input (request body, next-phase cursor,
 * etc.) and gets rewritten by the framework on every continueAs() call.
 * `progress` is executor-owned structured counters (per-stanza maps,
 * batch offsets). `result` is executor-owned output (created-entity
 * manifests, sent-payload summaries). The three first-class counters —
 * `totalItems`, `processedItems`, `failedItems` — stay columns so list
 * screens get a cheap progress readout without parsing JSON.
 */
final class Job implements DataModel, HasSingleIntIdentity
{
    use WithSingleIntIdentity;
    use WithCreatedDate;
    use WithModifiedDate;

    public const STATUS_QUEUED = 'queued';
    public const STATUS_RUNNING = 'running';
    public const STATUS_COMPLETE = 'complete';
    public const STATUS_FAILED = 'failed';

    protected int $orgId;
    protected string $jobId;
    protected string $type;
    protected ?string $subtype;
    protected string $status;
    protected int $totalItems;
    protected int $processedItems;
    protected int $failedItems;

    /** @var array<string, mixed> */
    protected array $payload;

    /** @var array<string, mixed> */
    protected array $progress;

    /** @var array<string, mixed> */
    protected array $result;

    protected ?string $errorMessage;
    protected ?DateTime $completedDate;
    protected int $attempts;
    protected ?DateTime $nextAttemptDate;
    protected ?string $idempotencyKey;
    protected ?DateTime $claimedUntil;
    protected ?string $claimMark;

    /**
     * @param array<string, mixed> $payload
     * @param array<string, mixed> $progress
     * @param array<string, mixed> $result
     */
    public function __construct(
        int       $id,
        int       $orgId,
        string    $jobId,
        string    $type,
        ?string   $subtype = null,
        string    $status = self::STATUS_QUEUED,
        int       $totalItems = 0,
        int       $processedItems = 0,
        int       $failedItems = 0,
        array     $payload = [],
        array     $progress = [],
        array     $result = [],
        ?string   $errorMessage = null,
        ?DateTime $createdDate = null,
        ?DateTime $modifiedDate = null,
        ?DateTime $completedDate = null,
        int       $attempts = 0,
        ?DateTime $nextAttemptDate = null,
        ?string   $idempotencyKey = null,
        ?DateTime $claimedUntil = null,
        ?string   $claimMark = null
    ) {
        $this->id = $id;
        $this->orgId = $orgId;
        $this->jobId = $jobId;
        $this->type = $type;
        $this->subtype = $subtype;
        $this->status = $status;
        $this->totalItems = $totalItems;
        $this->processedItems = $processedItems;
        $this->failedItems = $failedItems;
        $this->payload = $payload;
        $this->progress = $progress;
        $this->result = $result;
        $this->errorMessage = $errorMessage;
        $this->modifiedDate = $modifiedDate ?? new DateTime();
        $this->createdDate = $createdDate ?? clone $this->modifiedDate;
        $this->completedDate = $completedDate;
        $this->attempts = $attempts;
        $this->nextAttemptDate = $nextAttemptDate;
        $this->idempotencyKey = $idempotencyKey;
        $this->claimedUntil = $claimedUntil;
        $this->claimMark = $claimMark;
    }

    public function getOrgId(): int
    {
        return $this->orgId;
    }

    public function getJobId(): string
    {
        return $this->jobId;
    }

    public function getType(): string
    {
        return $this->type;
    }

    public function getSubtype(): ?string
    {
        return $this->subtype;
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    public function getTotalItems(): int
    {
        return $this->totalItems;
    }

    public function getProcessedItems(): int
    {
        return $this->processedItems;
    }

    public function getFailedItems(): int
    {
        return $this->failedItems;
    }

    /** @return array<string, mixed> */
    public function getPayload(): array
    {
        return $this->payload;
    }

    /** @return array<string, mixed> */
    public function getProgress(): array
    {
        return $this->progress;
    }

    /** @return array<string, mixed> */
    public function getResult(): array
    {
        return $this->result;
    }

    public function getErrorMessage(): ?string
    {
        return $this->errorMessage;
    }

    public function getCompletedDate(): ?DateTime
    {
        return $this->completedDate;
    }

    /**
     * How many tries have failed so far. Only a retrying executor's jobs
     * count them.
     */
    public function getAttempts(): int
    {
        return $this->attempts;
    }

    /**
     * When the next try is due, while the job waits after a failed try.
     */
    public function getNextAttemptDate(): ?DateTime
    {
        return $this->nextAttemptDate;
    }

    public function getIdempotencyKey(): ?string
    {
        return $this->idempotencyKey;
    }

    /**
     * Until when the task that claimed the job holds it. A running job whose
     * claim has passed lost its worker, and another task may take it over.
     * Null for a job that is not running, or that started before claims had
     * an end.
     */
    public function getClaimedUntil(): ?DateTime
    {
        return $this->claimedUntil;
    }

    /**
     * The mark the claim wrote, so the task that claimed the job can tell its
     * own claim from a competing one ({@see \Siren\Jobs\Service\Services\JobService::claim()}).
     */
    public function getClaimMark(): ?string
    {
        return $this->claimMark;
    }

    public function isTerminal(): bool
    {
        return $this->status === self::STATUS_COMPLETE || $this->status === self::STATUS_FAILED;
    }
}
