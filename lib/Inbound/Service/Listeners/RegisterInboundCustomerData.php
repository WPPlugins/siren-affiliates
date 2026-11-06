<?php

namespace Siren\Inbound\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Customers\Core\Events\CustomerDataSourceRegistryInitiated;
use Siren\Inbound\Service\CustomerData\InboundOrdersCustomerDataSource;
use Siren\Inbound\Service\CustomerData\SiteChecksCustomerDataSource;

/**
 * Lets a shopper's erasure reach the orders Siren Cloud holds for a checkout
 * claim, the test deliveries it shows, and the site checks on their
 * opportunities.
 *
 * @implements CanHandle<CustomerDataSourceRegistryInitiated>
 */
class RegisterInboundCustomerData implements CanHandle
{
    public function __construct(
        protected InboundOrdersCustomerDataSource $orders,
        protected SiteChecksCustomerDataSource $siteChecks
    ) {
    }

    /**
     * @param CustomerDataSourceRegistryInitiated $event
     */
    public function handle(Event $event): void
    {
        $event->addSource($this->orders);
        $event->addSource($this->siteChecks);
    }
}
