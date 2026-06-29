<?php

namespace Siren\Transactions\Core\Models;

use DateTime;
use Siren\Vendor\PHPNomad\Database\Traits\WithCreatedDate;
use Siren\Vendor\PHPNomad\Database\Traits\WithModifiedDate;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\HasSingleIntIdentity;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithSingleIntIdentity;

final class Transaction implements DataModel, HasSingleIntIdentity
{
    use WithSingleIntIdentity;
    use WithCreatedDate;

    protected int $conversionId;
    protected string $status;

    public function __construct(
        int $id,
        string $status,
        ?DateTime $createdDate = null
    )
    {
        $this->id = $id;
        $this->status = $status;
        $this->createdDate = $createdDate;
    }

    public function getStatus(): string
    {
        return $this->status;
    }
}