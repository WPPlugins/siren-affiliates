<?php

namespace Siren\Commerce\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Commerce\Models\CustomerFact;

/**
 * The store deleted a customer.
 *
 * It marks the identity deleted, for a customer Siren already keeps. It is
 * not an erasure: a store may delete an account and keep its orders.
 *
 * @see CustomerFact
 */
final class CustomerDeleted implements Event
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
        return 'customer_deleted';
    }
}
