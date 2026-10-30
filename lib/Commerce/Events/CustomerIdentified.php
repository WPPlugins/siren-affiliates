<?php

namespace Siren\Commerce\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Commerce\Models\CustomerFact;

/**
 * A shopper the store saw in a tracked session was identified: they signed in,
 * registered, or checked out with an account or an email.
 *
 * It carries the shopper's opportunity. Siren keeps a customer only for a
 * shopper who touches its data, so this is the event that creates one: on a
 * sale always, and on a sign-in only when the visit was referred.
 *
 * @see CustomerFact
 */
final class CustomerIdentified implements Event
{
    /**
     * @param bool $onSale Whether a sale named the shopper, such as a checkout. A sale is Siren data, so it always keeps the customer. A sign-in keeps one only when the visit was referred.
     */
    public function __construct(private readonly CustomerFact $fact, private readonly bool $onSale = false)
    {
    }

    public function isOnSale(): bool
    {
        return $this->onSale;
    }

    public function getFact(): CustomerFact
    {
        return $this->fact;
    }

    public static function getId(): string
    {
        return 'customer_identified';
    }
}
