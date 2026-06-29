<?php

namespace Siren\Distributions\Core\Models;

use DateTime;
use Siren\Vendor\PHPNomad\Database\Traits\WithCreatedDate;
use Siren\Vendor\PHPNomad\Database\Traits\WithModifiedDate;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\HasSingleIntIdentity;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithSingleIntIdentity;

final class Distribution implements DataModel, HasSingleIntIdentity
{
    use WithSingleIntIdentity;
    use WithCreatedDate;
    use WithModifiedDate;

    protected string $status;
    protected int $collaboratorId;
    protected int $distributorId;
    protected int $value;
    protected DateTime $triggerDate;

    public function __construct(
        int       $id,
        int $distributorId,
        int $value,
        string $status,
        DateTime $triggerDate,
        ?DateTime $createdDate = null,
        ?DateTime $modifiedDate = null
    )
    {
        $this->status = $status;
        $this->value = $value;
        $this->id = $id;
        $this->distributorId = $distributorId;
        $this->triggerDate = $triggerDate;
        $this->modifiedDate = $modifiedDate ?? new DateTime();
        $this->createdDate = $createdDate ?? clone $this->modifiedDate;
    }

    public function getTriggerDate(): DateTime
    {
        return $this->triggerDate;
    }

    /**
     * Retrieves the total value allocated for this distribution.
     *
     * @return int The distribution value in the smallest unit of the currency or points.
     */
    public function getValue(): int
    {
        return $this->value;
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    public function getDistributorId(): int
    {
        return $this->distributorId;
    }
}