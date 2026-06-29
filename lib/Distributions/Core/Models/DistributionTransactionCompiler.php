<?php

namespace Siren\Distributions\Core\Models;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\HasSingleIntIdentity;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithSingleIntIdentity;

class DistributionTransactionCompiler implements DataModel, HasSingleIntIdentity
{
    use WithSingleIntIdentity;

    protected int $distributionId;
    protected string $transactionCompiler;

    public function __construct(
        int    $id,
        int    $distributionId,
        string $transactionCompiler
    )
    {
        $this->id = $id;
        $this->distributionId = $distributionId;
        $this->transactionCompiler = $transactionCompiler;
    }

    public function getDistributionId(): int
    {
        return $this->distributionId;
    }

    public function getTransactionCompiler(): string
    {
        return $this->transactionCompiler;
    }
}