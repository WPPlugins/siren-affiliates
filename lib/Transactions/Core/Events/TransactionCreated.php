<?php

namespace Siren\Transactions\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Transactions\Core\Datastores\Interfaces\HasTransaction;
use Siren\Transactions\Core\Models\Transaction;

class TransactionCreated implements Event, HasTransaction
{
    protected Transaction $transaction;

    public function __construct(Transaction $transaction)
    {
        $this->transaction = $transaction;
    }

    public function getTransaction(): Transaction
    {
        return $this->transaction;
    }

    public static function getId(): string
    {
        return 'transaction_created';
    }
}