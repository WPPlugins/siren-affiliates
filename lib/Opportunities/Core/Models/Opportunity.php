<?php

namespace Siren\Opportunities\Core\Models;

use DateTime;
use Siren\Vendor\PHPNomad\Database\Traits\WithCreatedDate;
use Siren\Vendor\PHPNomad\Database\Traits\WithModifiedDate;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\HasSingleIntIdentity;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithSingleIntIdentity;

final class Opportunity implements DataModel, HasSingleIntIdentity
{
    use WithSingleIntIdentity;
    use WithCreatedDate;
    use WithModifiedDate;

    protected string $status;
    protected DateTime $lastTriggered;

    public function __construct(
        int       $id,
        string    $status,
        ?DateTime $lastTriggered = null,
        ?DateTime $createdDate = null,
        ?DateTime $modifiedDate = null
    )
    {
        $this->id = $id;
        $this->modifiedDate = $modifiedDate ?? new DateTime();
        $this->createdDate = $createdDate ?? clone $this->modifiedDate;
        $this->lastTriggered = $lastTriggered ?? clone $this->modifiedDate;
        $this->status = $status;
    }

    /**
     * Returns the current status of this opportunity.
     *
     * @return string
     */
    public function getStatus(): string
    {
        return $this->status;
    }


    public function getLastTriggered(): DateTime
    {
        return $this->lastTriggered;
    }
}