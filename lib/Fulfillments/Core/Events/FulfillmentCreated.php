<?php

namespace Siren\Fulfillments\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Fulfillments\Core\Models\Fulfillment;
use Siren\Fulfillments\Core\Models\PayoutActor;

class FulfillmentCreated implements Event
{
    protected Fulfillment $fulfillment;

    /**
     * @param PayoutActor|null $actor The member who generated payouts by hand, or null when Siren did.
     */
    public function __construct(Fulfillment $fulfillment, protected readonly ?PayoutActor $actor = null)
    {
        $this->fulfillment = $fulfillment;
    }

    /**
     * The member who generated payouts by hand, or null when Siren did. A
     * note names this member, never whoever happens to be signed in.
     */
    public function getActor(): ?PayoutActor
    {
        return $this->actor;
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
