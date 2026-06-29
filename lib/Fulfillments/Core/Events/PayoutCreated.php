<?php

namespace Siren\Fulfillments\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Fulfillments\Core\Models\Payout;

class PayoutCreated implements Event
{
    protected Payout $payout;

    public function __construct(Payout $payout)
    {
        $this->payout = $payout;
    }

    public function getPayout(): Payout
    {
        return $this->payout;
    }

    public static function getId(): string
    {
        return 'payout_created';
    }
}
