<?php

namespace Siren\Conversions\Engine\Core\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Commerce\Events\SaleRecorded;
use Siren\Commerce\Events\SaleTriggered;
use Siren\Conversions\Core\Events\SaleReadyToAward;
use Siren\Transactions\Core\Exceptions\TransactionAlreadyRecorded;
use Siren\Transactions\Core\Services\TransactionCreateService;

/**
 * The first step of every sale: it writes the sale's transaction, whether or
 * not the sale has an opportunity and whether or not a program takes sales.
 *
 * A store's sales are Siren data. Some distributions pay on a store's total
 * sales, and a merchant can credit a sale by hand later, so a sale nobody
 * referred is recorded like any other (Conversation 9842).
 *
 * The transaction goes through {@see TransactionCreateService}, which keeps
 * one transaction per order. It carries the sale's opportunity, so a referred
 * sale can be told from one that had none. Then, in this order:
 *
 *  1. {@see SaleRecorded} fires, and the records kept about the sale, such as
 *     its customer and the customer's collaborator links, are written.
 *  2. {@see SaleReadyToAward} fires, and {@see InitializeSaleConversion}
 *     works out what the sale earns, on the transaction written here. A sale
 *     with no opportunity earns nothing and stops there.
 *
 * The two are separate events so the order holds whichever package loads
 * first: everything kept about the sale is in place before it is scored.
 *
 * A sale whose order already has a transaction records nothing and earns
 * nothing here. The delivery that recorded the order awards it. A sale whose
 * transaction could not be written, because a line was out of range or the
 * datastore failed and logged it, earns nothing either.
 *
 * Nothing here is metered. Usage counts engagements and metric computations,
 * and a sale with no opportunity raises neither.
 *
 * @implements CanHandle<SaleTriggered>
 */
class RecordSale implements CanHandle
{
    public function __construct(
        protected TransactionCreateService $transactions,
        protected EventStrategy $events
    ) {
    }

    /**
     * @param SaleTriggered $event
     */
    public function handle(Event $event): void
    {
        try {
            $transaction = $this->transactions->maybeCreateTransaction(
                $event->getTransactionDetails(),
                $event->getBindingId(),
                $event->getBindingDataType(),
                $event->getOpportunityId()
            );
        } catch (TransactionAlreadyRecorded $e) {
            return;
        }

        if ($transaction === null) {
            return;
        }

        $this->events->broadcast(new SaleRecorded($transaction, $event->getOpportunityId(), $event->getCustomer()));
        $this->events->broadcast(new SaleReadyToAward($event, $transaction));
    }
}
