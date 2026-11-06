<?php

namespace Siren\Transactions\Core\Datastores\Interfaces;

use Siren\Transactions\Core\Models\Transaction;

interface HasTransaction
{
    /**
     * @return Transaction|null Lead conversions have no financial transaction.
     */
    public function getTransaction(): ?Transaction;
}
