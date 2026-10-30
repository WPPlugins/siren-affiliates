<?php

namespace Siren\Coupons\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Coupons\Service\CustomerData\CouponUsesCustomerDataSource;
use Siren\Customers\Core\Events\CustomerDataSourceRegistryInitiated;

/**
 * Lets a shopper's export and erasure reach the coupon codes they used.
 *
 * @implements CanHandle<CustomerDataSourceRegistryInitiated>
 */
class RegisterCouponCustomerData implements CanHandle
{
    public function __construct(protected CouponUsesCustomerDataSource $uses)
    {
    }

    /**
     * @param CustomerDataSourceRegistryInitiated $event
     */
    public function handle(Event $event): void
    {
        $event->addSource($this->uses);
    }
}
