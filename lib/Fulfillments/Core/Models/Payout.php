<?php

namespace Siren\Fulfillments\Core\Models;

use DateTime;
use Siren\Vendor\PHPNomad\Database\Traits\WithCreatedDate;
use Siren\Vendor\PHPNomad\Database\Traits\WithModifiedDate;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\HasSingleIntIdentity;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithSingleIntIdentity;
use Siren\Commerce\Models\Amount;

final class Payout implements DataModel, HasSingleIntIdentity
{
    use WithSingleIntIdentity;
    use WithCreatedDate;
    use WithModifiedDate;

    protected string $status;
    protected int $collaboratorId;
    protected int $value;
    protected string $currency;
    protected int $fulfillmentId;
    protected ?DateTime $datePaid;

    public function __construct(
        int       $id,
        int       $value,
        string    $currency,
        string    $status,
        int       $collaboratorId,
        int       $fulfillmentId,
        ?DateTime $datePaid = null,
        ?DateTime $createdDate = null,
        ?DateTime $modifiedDate = null
    )
    {
        $this->id = $id;
        $this->modifiedDate = $modifiedDate ?? new DateTime();
        $this->createdDate = $createdDate ?? clone $this->modifiedDate;
        $this->value = $value;
        $this->status = $status;
        $this->currency = $currency;
        $this->collaboratorId = $collaboratorId;
        $this->fulfillmentId = $fulfillmentId;
        $this->datePaid = $datePaid;
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    public function getValue(): int
    {
        return $this->value;
    }

    public function getCurrency(): string
    {
        return $this->currency;
    }

    public function getCollaboratorId(): int
    {
        return $this->collaboratorId;
    }

    public function getFulfillmentId(): int
    {
        return $this->fulfillmentId;
    }

    public function getPaidDate(): ?DateTime
    {
        return $this->datePaid;
    }
}