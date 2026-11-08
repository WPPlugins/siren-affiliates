<?php
/**
 * @license GPL-2.0-or-later
 *
 * Modified by Alex Standiford on 08-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\Novatorius\Tasks\MySql\Models;

use DateTime;
use Siren\Vendor\PHPNomad\Database\Traits\WithCreatedDate;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\HasSingleIntIdentity;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithSingleIntIdentity;

/**
 * A queued task row. Named TaskRecord to avoid colliding with the
 * PHPNomad\Tasks\Interfaces\Task value-object contract it carries.
 */
final class TaskRecord implements DataModel, HasSingleIntIdentity
{
    use WithSingleIntIdentity;
    use WithCreatedDate;

    public function __construct(
        int               $id,
        protected string  $type,
        protected string  $lane,
        protected string  $payload,
        protected string  $status,
        protected int     $attempts,
        protected int     $maxAttempts,
        protected int     $priority,
        protected ?string $lastError = null,
        protected ?DateTime $availableAt = null,
        protected ?DateTime $claimedAt = null,
        protected ?DateTime $completedAt = null,
        ?DateTime         $createdDate = null,
        protected ?float  $estimatedSeconds = null,
        protected ?string $resourceKey = null
    ) {
        $this->id = $id;
        if ($createdDate !== null) {
            $this->createdDate = $createdDate;
        }
    }

    public function getIdentity(): array
    {
        return ['id' => $this->id];
    }

    public function getType(): string
    {
        return $this->type;
    }

    public function getLane(): string
    {
        return $this->lane;
    }

    public function getPayload(): string
    {
        return $this->payload;
    }

    public function getDecodedPayload(): array
    {
        return json_decode($this->payload, true) ?: [];
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    public function getAttempts(): int
    {
        return $this->attempts;
    }

    public function getMaxAttempts(): int
    {
        return $this->maxAttempts;
    }

    public function getPriority(): int
    {
        return $this->priority;
    }

    public function getLastError(): ?string
    {
        return $this->lastError;
    }

    public function getAvailableAt(): ?DateTime
    {
        return $this->availableAt;
    }

    public function getClaimedAt(): ?DateTime
    {
        return $this->claimedAt;
    }

    public function getCompletedAt(): ?DateTime
    {
        return $this->completedAt;
    }

    /** Scheduler's predicted wall-seconds; null when no cost model applied. */
    public function getEstimatedSeconds(): ?float
    {
        return $this->estimatedSeconds;
    }

    /** The resource (model) this task contends for; null when unscheduled. */
    public function getResourceKey(): ?string
    {
        return $this->resourceKey;
    }

    /**
     * The created date when the record carries one, null when it does not.
     *
     * {@see WithCreatedDate} types its property and leaves it uninitialized,
     * so `getCreatedDate()` throws rather than returning null on a record
     * hydrated without a date — a direct caller, or a row from before the
     * column was written. Callers that can carry on without an age ask here.
     */
    public function getCreatedDateOrNull(): ?DateTime
    {
        return isset($this->createdDate) ? $this->createdDate : null;
    }
}
