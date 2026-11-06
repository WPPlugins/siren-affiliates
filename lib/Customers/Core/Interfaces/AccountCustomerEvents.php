<?php

namespace Siren\Customers\Core\Interfaces;

use Siren\Commerce\Events\CustomerUpdated;

/** Reads current customer details for an account held by the platform. */
interface AccountCustomerEvents
{
    public function updated(mixed $accountId): ?CustomerUpdated;
}
