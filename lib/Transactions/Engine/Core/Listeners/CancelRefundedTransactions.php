<?php

namespace Siren\Transactions\Engine\Core\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Commerce\Events\RefundTriggered;
use Siren\Transactions\Core\Datastores\Transaction\Interfaces\TransactionDatastore;

/**
 * @extends CanHandle<RefundTriggered>
 */
class CancelRefundedTransactions implements CanHandle
{
    protected TransactionDatastore $transactions;

    public function __construct(TransactionDatastore $transactions)
    {
        $this->transactions = $transactions;
    }

    public function handle(Event $event): void
    {
        $id = $event->getTransaction()->getId();

        $this->transactions->update($id, [
            'status' => 'cancelled'
        ]);
    }
}