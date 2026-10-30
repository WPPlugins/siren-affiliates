<?php

namespace Siren\Transactions\Core\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Transactions\Core\Events\TransactionResolverRegistryInitiated;
use Siren\Transactions\Core\Models\Transaction;

class RegisterCoreTransactionResolvers implements CanHandle
{
    /**
     * Registers core transaction field resolvers for basic transaction data.
     *
     * @param TransactionResolverRegistryInitiated $event The registry event to add resolvers to
     * @return void
     */
    public function handle(Event $event): void
    {
        $event->addResolver('id', fn(Transaction $transaction) => $transaction->getId());
        $event->addResolver('status', fn(Transaction $transaction) => $transaction->getStatus());
        $event->addResolver('dateCreated', fn(Transaction $transaction) => $transaction->getCreatedDate());
        // Whether an admin sent the sale as a test. Lists mark it.
        $event->addResolver('isTest', fn(Transaction $transaction) => $transaction->isTest());
    }
}
