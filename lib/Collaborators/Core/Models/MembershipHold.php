<?php

namespace Siren\Collaborators\Core\Models;

use DateTimeInterface;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\HasSingleIntIdentity;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithSingleIntIdentity;

/**
 * One cause's hold on one membership: who or what put a collaborator in a
 * program, distributor or collaborator group, since when, until when, and
 * how the hold ended.
 *
 * The membership row is the truth. A hold is the history of a row and the
 * reason for it. In this slice a hold writes and deletes no row by itself.
 * An open hold whose row is gone changes nothing, and the next add or
 * removal of that collaborator at that place ends it as unknown.
 *
 * The columns the enroller slice needs are here from the start, so the
 * table never changes shape. In this slice every ending is finished when
 * it is written, nothing sets an end date, and the retry columns stay at
 * their defaults:
 * - finishedAt: when everything its ending called for was done.
 * - attempts, nextAttemptAt, lastError and deadAt: how often finishing its
 *   ending failed, when it may be tried again, the last error, and when it
 *   was given up on.
 * - rowData: the membership row's own fields, kept when a removal deleted
 *   the row. How a put-back uses them is the enroller slice's question.
 * - restoredFromId: the ended hold a put-back reopened as this one.
 */
final class MembershipHold implements DataModel, HasSingleIntIdentity
{
    use WithSingleIntIdentity;

    /**
     * @param array<string, mixed>|null $rowData
     */
    public function __construct(
        int $id,
        private readonly int $collaboratorId,
        private readonly string $placeType,
        private readonly int $placeId,
        private readonly string $source,
        private readonly ?int $sourceId,
        private readonly ?DateTimeInterface $startedAt,
        private readonly ?DateTimeInterface $endsAt = null,
        private readonly ?DateTimeInterface $endedAt = null,
        private readonly ?string $endSource = null,
        private readonly ?int $endSourceId = null,
        private readonly ?int $depth = null,
        private readonly ?int $endDepth = null,
        private readonly ?DateTimeInterface $finishedAt = null,
        private readonly int $attempts = 0,
        private readonly ?DateTimeInterface $nextAttemptAt = null,
        private readonly ?string $lastError = null,
        private readonly ?DateTimeInterface $deadAt = null,
        private readonly ?array $rowData = null,
        private readonly ?int $restoredFromId = null,
        private readonly ?DateTimeInterface $recordedAt = null
    ) {
        $this->id = $id;
    }

    public function getCollaboratorId(): int
    {
        return $this->collaboratorId;
    }

    public function getPlaceType(): string
    {
        return $this->placeType;
    }

    public function getPlaceId(): int
    {
        return $this->placeId;
    }

    public function getPlace(): MembershipPlace
    {
        return new MembershipPlace($this->placeType, $this->placeId);
    }

    public function getSource(): string
    {
        return $this->source;
    }

    public function getSourceId(): ?int
    {
        return $this->sourceId;
    }

    /** Null for a membership from before history, whose start nobody knows. */
    public function getStartedAt(): ?DateTimeInterface
    {
        return $this->startedAt;
    }

    public function getEndsAt(): ?DateTimeInterface
    {
        return $this->endsAt;
    }

    public function getEndedAt(): ?DateTimeInterface
    {
        return $this->endedAt;
    }

    public function getEndSource(): ?string
    {
        return $this->endSource;
    }

    public function getEndSourceId(): ?int
    {
        return $this->endSourceId;
    }

    /** The chain depth of the cause that opened it, when the cause had one. */
    public function getDepth(): ?int
    {
        return $this->depth;
    }

    /** The chain depth of the cause that ended it, when the cause had one. */
    public function getEndDepth(): ?int
    {
        return $this->endDepth;
    }

    public function isOpen(): bool
    {
        return $this->endedAt === null;
    }

    public function getFinishedAt(): ?DateTimeInterface
    {
        return $this->finishedAt;
    }

    public function getAttempts(): int
    {
        return $this->attempts;
    }

    public function getNextAttemptAt(): ?DateTimeInterface
    {
        return $this->nextAttemptAt;
    }

    public function getLastError(): ?string
    {
        return $this->lastError;
    }

    public function getDeadAt(): ?DateTimeInterface
    {
        return $this->deadAt;
    }

    /** The cause that ended it, or null while it is open. */
    public function getEndCause(): ?MembershipCause
    {
        if ($this->endSource === null) {
            return null;
        }

        return new MembershipCause(\Siren\Collaborators\Core\Enums\MembershipSource::from($this->endSource), $this->endSourceId, $this->endDepth);
    }

    /** @return array<string, mixed>|null */
    public function getRowData(): ?array
    {
        return $this->rowData;
    }

    public function getRestoredFromId(): ?int
    {
        return $this->restoredFromId;
    }

    /**
     * When the hold's row was written, as its dateCreated column says, read
     * back and never written by the model (slice 26). Null for a hold that
     * was not read from storage, such as the unknown hold holdsOf() gives a
     * membership from before history.
     */
    public function getRecordedAt(): ?DateTimeInterface
    {
        return $this->recordedAt;
    }
}
