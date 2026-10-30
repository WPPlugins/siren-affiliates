<?php

namespace Siren\Commerce\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Commerce\Models\CustomerFact;

/**
 * The store changed a customer, such as their email or name.
 *
 * It changes only a customer Siren already keeps.
 *
 * @see CustomerFact
 */
final class CustomerUpdated implements Event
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
        return 'customer_updated';
    }
}
