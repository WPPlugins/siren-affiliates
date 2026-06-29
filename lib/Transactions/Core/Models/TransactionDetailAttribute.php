<?php

namespace Siren\Transactions\Core\Models;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;

class TransactionDetailAttribute implements DataModel
{
    protected int $transactionDetailId;
    protected string $key;
    protected $value;

    public function __construct(
        int $transactionDetailId,
        string $key,
        $value
    )
    {
        $this->transactionDetailId = $transactionDetailId;
        $this->key = $key;
        $this->value = $value;
    }

    public function getTransactionDetailId(): int
    {
        return $this->transactionDetailId;
    }

    public function getKey(): string
    {
        return $this->key;
    }

    public function getValue()
    {
        return $this->value;
    }

    public function getIdentity(): array
    {
        return ['transactionDetailId' => $this->getTransactionDetailId(), 'key' => $this->getKey()];
    }
}