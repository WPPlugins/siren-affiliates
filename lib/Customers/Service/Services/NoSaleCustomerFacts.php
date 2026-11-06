<?php

namespace Siren\Customers\Service\Services;

use Siren\Commerce\Models\CustomerFact;
use Siren\Customers\Core\Interfaces\SaleCustomerFacts;

/**
 * A platform that holds no store's orders, such as Siren Cloud, whose older
 * sales came from webhooks it did not keep. Every order names no one here.
 */
class NoSaleCustomerFacts implements SaleCustomerFacts
{
    public function factFor(string $orderType, string $orderId): ?CustomerFact
    {
        return null;
    }

    public function orderTypes(): array
    {
        return [];
    }

    public function isReady(): bool
    {
        return true;
    }
}
