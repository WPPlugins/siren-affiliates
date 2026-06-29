<?php

namespace Siren\Fulfillments\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Fulfillments\Core\Models\Fulfillment;

class FulfillmentCreated implements Event
{
    protected Fulfillment $fulfillment;

    public function __construct(Fulfillment $fulfillment)
    {
        $this->fulfillment = $fulfillment;
    }

    public function getFulfillment(): Fulfillment
    {
        return $this->fulfillment;
    }

    public static function getId(): string
    {
        return 'fulfillment_created';
    }
}
