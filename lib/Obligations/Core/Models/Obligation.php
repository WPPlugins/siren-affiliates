<?php

namespace Siren\Obligations\Core\Models;

use DateTime;
use Siren\Vendor\PHPNomad\Database\Traits\WithCreatedDate;
use Siren\Vendor\PHPNomad\Database\Traits\WithModifiedDate;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\HasSingleIntIdentity;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithSingleIntIdentity;

final class Obligation implements DataModel, HasSingleIntIdentity
{
    use WithSingleIntIdentity;
    use WithCreatedDate;
    use WithModifiedDate;

    protected string $status;
    protected int $collaboratorId;
    protected string $awardType;
    protected int $value;
    protected ?DateTime $fulfillmentDate;
    protected ?int $payoutId;

    public function __construct(
        int       $id,
        int       $collaboratorId,
        string    $status,
        string    $awardType,
        int       $value,
        ?int      $payoutId = null,
        ?DateTime $createdDate = null,
        ?DateTime $modifiedDate = null
    )
    {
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
}