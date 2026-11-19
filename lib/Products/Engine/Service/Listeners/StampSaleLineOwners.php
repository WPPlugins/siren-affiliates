<?php

namespace Siren\Products\Engine\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Products\Core\Services\SaleLineOwners;
use Siren\Transactions\Core\Events\TransactionCreateRequested;

/**
 * Names the owners of each line of a sale as Siren records it.
 *
 * Every sale and renewal Siren records asks for its transaction first: a
 * WordPress store's own, one a connected site forwards from any platform, an
 * inbound Stripe or Shopify order, a storefront claim, a held order and one
 * sent to the REST API. So this is the one place a line's owners are
 * written, from Siren's own product records ({@see SaleLineOwners}), and
 * the owners a store sent are replaced before anything is stored.
 *
 * It's registered with the Products engine, which runs wherever sales are
 * recorded. A site that sends its sales to Siren Cloud records none, and
 * Siren Cloud names their owners when it records them.
 *
 * @implements CanHandle<TransactionCreateRequested>
 */
class StampSaleLineOwners implements CanHandle
{
    public function __construct(protected SaleLineOwners $owners)
    {
    }

    /**
     * @param TransactionCreateRequested $event
     */
    public function handle(Event $event): void
    {
        $event->setTransactionDetails($this->owners->forOrderType($event->getBindingDataType(), $event->getTransactionDetails()));
    }
}
