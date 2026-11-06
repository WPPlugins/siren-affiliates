<?php

namespace Siren\Commerce\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Commerce\Models\CustomerFact;

/** The customer named by a sale copied to Siren Cloud before customer records. */
final class EarlierSaleCustomerIdentified implements Event
{
    public function __construct(
        private readonly string $bindingType,
        private readonly string $bindingId,
        private readonly CustomerFact $fact
    ) {
    }

    public function getBindingType(): string { return $this->bindingType; }
    public function getBindingId(): string { return $this->bindingId; }
    public function getFact(): CustomerFact { return $this->fact; }

    public static function getId(): string
    {
        return 'earlier_sale_customer_identified';
    }
}
