<?php

namespace Siren\Commerce\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Transactions\Core\Datastores\Interfaces\HasTransaction;
use Siren\Transactions\Core\Models\Transaction;

class TransactionCompleted implements Event, HasTransaction
{
    protected Transaction $transaction;

    public function __construct(Transaction $transaction)
    {
        $this->transaction = $transaction;
    }

    /**
     * @return Transaction
     */
    public function getTransaction(): Transaction
    {
        return $this->transaction;
    }

    public static function getId(): string
    {
        return 'transaction_completed';
    }
}