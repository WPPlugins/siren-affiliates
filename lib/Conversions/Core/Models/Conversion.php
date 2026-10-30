<?php

namespace Siren\Conversions\Core\Models;

use DateTime;
use Siren\Vendor\PHPNomad\Database\Traits\WithCreatedDate;
use Siren\Vendor\PHPNomad\Database\Traits\WithModifiedDate;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\HasSingleIntIdentity;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithSingleIntIdentity;

final class Conversion implements DataModel, HasSingleIntIdentity
{
    /**
     * The longest conversion type a conversion can store. The database
     * storage sizes its column from this, and the REST routes validate
     * against it, so the two cannot drift apart.
     */
    public const TYPE_LENGTH = 255;

    use WithSingleIntIdentity;
    use WithCreatedDate;
    use WithModifiedDate;

    protected int $engagementId;
    protected string $type;
    protected ?int $transactionId;
    protected string $status;
    protected ?int $obligationId;
    protected bool $wonZeroReward;

    /**
     * @param bool $wonZeroReward Whether the engagement won this conversion's reward and the reward came to nothing. See {@see wonZeroReward()}.
     */
    public function __construct(
        int       $id,
        int       $engagementId,
        ?int      $transactionId,
        ?int      $obligationId,
        string    $type,
        string    $status,
        ?DateTime $createdDate = null,
        ?DateTime $modifiedDate = null,
        bool      $wonZeroReward = false
    )
    {
        $this->id = $id;
        $this->wonZeroReward = $wonZeroReward;
        // The conversions table has no dateModified column, so hydration never
        // supplies $modifiedDate. Defaulting it to `new DateTime()` re-stamped
        // "modified = now" on every read (two reads seconds apart disagreed).
        // Fall back to the created date instead: with no persisted modified
        // timestamp, "modified" equals "created" and stays stable across reads.
        $this->createdDate = $createdDate ?? new DateTime();
        $this->modifiedDate = $modifiedDate ?? clone $this->createdDate;
        $this->engagementId = $engagementId;
        $this->transactionId = $transactionId;
        $this->obligationId = $obligationId;
        $this->status = $status;
        $this->type = $type;
    }

    /**
     * Gets the collaborator ID associated with this conversion.
     *
     * @return int
     */
    public function getEngagementId(): int
    {
        return $this->engagementId;
    }

    /**
     * @return int
     */
    public function getTransactionId(): ?int
    {
        return $this->transactionId;
    }

    /**
     * Returns the obligation ID associated with this conversion, or null if no obligation exists.
     *
     * @return int|null
     */
    public function getObligationId(): ?int
    {
        return $this->obligationId;
    }

    /**
     * Whether the engagement won this conversion's reward, and the reward
     * came to nothing, such as a share of a free trial's $0 first payment.
     *
     * The engine creates no obligation for a reward of nothing, so this is
     * what records the win. A reward worth something is recorded by its
     * obligation instead, and this stays false.
     */
    public function wonZeroReward(): bool
    {
        return $this->wonZeroReward;
    }

    /**
     * Whether the engagement won this conversion's reward, however much it
     * came to.
     *
     * A single-winner program, such as "newest engagement wins", gives every
     * other engagement on the sale a conversion that won nothing. Those have
     * no obligation and never won a reward of nothing.
     */
    public function hasWon(): bool
    {
        return $this->obligationId !== null || $this->wonZeroReward;
    }

    /**
     * @return string
     */
    public function getStatus(): string
    {
        return $this->status;
    }

    /**
     * Gets the conversion type, such as "visit" or "conversion".
     *
     * @return string
     */
    public function getType(): string
    {
        return $this->type;
    }

}