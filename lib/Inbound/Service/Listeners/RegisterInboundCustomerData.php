<?php

namespace Siren\Inbound\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Customers\Core\Events\CustomerDataSourceRegistryInitiated;
use Siren\Inbound\Service\CustomerData\InboundOrdersCustomerDataSource;

/**
 * Lets a shopper's erasure reach the orders Siren Cloud holds for a checkout
 * claim and the test deliveries it shows.
 *
 * @implements CanHandle<CustomerDataSourceRegistryInitiated>
 */
class RegisterInboundCustomerData implements CanHandle
{
    public function __construct(protected InboundOrdersCustomerDataSource $orders)
    {
    }

    /**
     * @param CustomerDataSourceRegistryInitiated $event
     */
    public function handle(Event $event): void
    {
        $event->addSource($this->orders);
    }
}
