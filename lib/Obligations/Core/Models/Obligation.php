<?php

namespace Siren\Obligations\Core\Models;

use DateTime;
use Siren\Vendor\PHPNomad\Database\Traits\WithCreatedDate;
use Siren\Vendor\PHPNomad\Database\Traits\WithModifiedDate;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\HasSingleIntIdentity;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithSingleIntIdentity;
use Siren\Obligations\Core\Enums\ObligationHoldReasons;
use Siren\Obligations\Core\Enums\ObligationStatuses;

final class Obligation implements DataModel, HasSingleIntIdentity, \Siren\Core\Interfaces\OwnedByCollaborator
{
    /**
     * The longest values these fields can store. The database storage sizes
     * its columns from these, and the REST routes validate against them, so
     * the two cannot drift apart.
     */
    public const AWARD_TYPE_LENGTH = 255;

    use WithSingleIntIdentity;
    use WithCreatedDate;
    use WithModifiedDate;

    protected string $status;
    protected int $collaboratorId;
    protected string $awardType;
    protected int $value;
    protected ?DateTime $fulfillmentDate;
    protected ?int $payoutId;

    /**
     * Why the engine held this reward for an admin's review, or null. One of
     * {@see ObligationHoldReasons}.
     */
    protected ?string $holdReason;

    public function __construct(
        int       $id,
        int       $collaboratorId,
        string    $status,
        string    $awardType,
        int       $value,
        ?int      $payoutId = null,
        ?DateTime $createdDate = null,
        ?DateTime $modifiedDate = null,
        ?string   $holdReason = null
    )
    {
        $this->holdReason = $holdReason === '' ? null : $holdReason;
        $this->id = $id;
        $this->modifiedDate = $modifiedDate ?? new DateTime();
        $this->createdDate = $createdDate ?? clone $this->modifiedDate;
        $this->collaboratorId = $collaboratorId;
        $this->status = $status;
        $this->awardType = $awardType;
        $this->value = $value;
        $this->payoutId = $payoutId;
    }

    public function getCollaboratorId(): int
    {
        return $this->collaboratorId;
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    /**
     * Returns the award type identifier for this obligation.
     *
     * @return string
     */
    public function getAwardType(): string
    {
        return $this->awardType;
    }

    public function getValue(): int
    {
        return $this->value;
    }

    /**
     * Returns the payout ID associated with this obligation, if any.
     *
     * @return int|null The payout identifier, or null if no payout has been assigned.
     */
    public function getPayoutId(): ?int
    {
        return $this->payoutId;
    }

    /**
     * Why the engine held this reward for an admin's review, or null when it
     * never was. The reason stays after the review, as the record of why the
     * reward waited.
     */
    public function getHoldReason(): ?string
    {
        return $this->holdReason;
    }

    /**
     * Whether the reward is waiting for an admin's review now: it was held,
     * and it is still a draft. Approving or rejecting it ends the wait.
     */
    public function isHeldForReview(): bool
    {
        return $this->holdReason !== null && $this->status === ObligationStatuses::Draft;
    }

    /**
     * Whether the reward came from a test sale. It is never paid, and it is
     * left out of balances and earnings, whatever its status.
     *
     * @see ObligationHoldReasons::TestSale
     */
    public function isFromTestSale(): bool
    {
        return $this->holdReason === ObligationHoldReasons::TestSale;
    }
}
