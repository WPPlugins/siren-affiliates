<?php

namespace Siren\Fulfillments\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Fulfillments\Core\Models\Fulfillment;

class FulfillmentStatusChanged implements Event
{
    protected Fulfillment $fulfillment;
    protected string $newStatus;

    public function __construct(Fulfillment $fulfillment, string $newStatus)
    {
        $this->fulfillment = $fulfillment;
        $this->newStatus = $newStatus;
    }

    public function getFulfillment(): Fulfillment
    {
        return $this->fulfillment;
    }

    public function getNewStatus(): string
    {
        return $this->newStatus;
    }

    public static function getId(): string
    {
        return 'fulfillment_status_changed';
    }
}
