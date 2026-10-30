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
    protected bool $isTest;

    /**
     * @param bool $isTest Whether an admin sent this sale as a test. See TestSaleContext.
     */
    public function __construct(
        int $id,
        string $status,
        ?DateTime $createdDate = null,
        bool $isTest = false
    )
    {
        $this->id = $id;
        $this->status = $status;
        $this->createdDate = $createdDate;
        $this->isTest = $isTest;
    }

    /**
     * Whether an admin sent this sale as a test. A test sale's rewards are
     * never paid, and it stays out of usage and reports until it is deleted.
     *
     * @see \Siren\Transactions\Core\Services\TestSaleContext
     */
    public function isTest(): bool
    {
        return $this->isTest;
    }

    public function getStatus(): string
    {
        return $this->status;
    }
}