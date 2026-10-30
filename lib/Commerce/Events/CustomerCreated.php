<?php

namespace Siren\Commerce\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Commerce\Models\CustomerFact;

/**
 * The store made a customer account.
 *
 * Siren keeps a customer only for a shopper who touches its data. An
 * account made in a tracked session, such as a registration after a
 * referral, carries the opportunity and creates a customer. Any other
 * account is left to the store.
 *
 * @see CustomerFact
 */
final class CustomerCreated implements Event
{
    public function __construct(private readonly CustomerFact $fact)
    {
    }

    public function getFact(): CustomerFact
    {
        return $this->fact;
    }

    public static function getId(): string
    {
        return 'customer_created';
    }
}
