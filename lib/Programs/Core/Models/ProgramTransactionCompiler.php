<?php

namespace Siren\Programs\Core\Models;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\HasSingleIntIdentity;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithSingleIntIdentity;

class ProgramTransactionCompiler implements DataModel, HasSingleIntIdentity
{
    use WithSingleIntIdentity;

    protected int $programId;
    protected string $transactionCompiler;

    public function __construct(
        int    $id,
        int    $programId,
        string $transactionCompiler
    )
    {
        $this->id = $id;
        $this->programId = $programId;
        $this->transactionCompiler = $transactionCompiler;
    }

    /**
     * Returns the program ID associated with this transaction compiler.
     *
     * @return int
     */
    public function getProgramId(): int
    {
        return $this->programId;
    }

    public function getTransactionCompiler(): string
    {
        return $this->transactionCompiler;
    }
}