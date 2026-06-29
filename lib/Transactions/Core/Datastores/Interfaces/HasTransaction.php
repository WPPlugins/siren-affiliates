<?php

namespace Siren\Transactions\Core\Datastores\Interfaces;

use Siren\Transactions\Core\Models\Transaction;

interface HasTransaction
{
    /**
     * @return Transaction
     */
    public function getTransaction(): Transaction;
}