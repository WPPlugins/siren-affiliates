<?php

namespace Siren\Fulfillments\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Fulfillments\Core\Models\Payout;
use Siren\Fulfillments\Core\Models\PayoutActor;

class PayoutCreated implements Event
{
    protected Payout $payout;

    /**
     * @param PayoutActor|null $actor The member who generated payouts by hand, or null when Siren did.
     */
    public function __construct(Payout $payout, protected readonly ?PayoutActor $actor = null)
    {
        $this->payout = $payout;
    }

    /**
     * The member who generated payouts by hand, or null when Siren did. A
     * note names this member, never whoever happens to be signed in.
     */
    public function getActor(): ?PayoutActor
    {
        return $this->actor;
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
