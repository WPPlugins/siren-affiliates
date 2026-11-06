<?php

namespace Siren\Transactions\Core\Models;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;

class TransactionDetailAttribute implements DataModel
{
    /**
     * The longest values these fields can store. The database storage sizes
     * its columns from these, and the REST routes validate against them, so
     * the two cannot drift apart.
     */
    public const DETAIL_KEY_LENGTH = 255;
    public const VALUE_LENGTH = 255;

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
        return ['transactionDetailId' => $this->getTransactionDetailId(), 'detailKey' => $this->getKey()];
    }
}
