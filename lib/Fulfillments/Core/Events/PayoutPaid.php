<?php

namespace Siren\Fulfillments\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Fulfillments\Core\Models\Payout;

class PayoutPaid implements Event
{
    protected Payout $payout;
    protected readonly ?int $actorId;

    /**
     * @param Payout $payout The payout that was paid.
     * @param int|null $actorId The member who marked it paid, or null when the engine settled it.
     */
    public function __construct(Payout $payout, ?int $actorId = null)
    {
        $this->payout = $payout;
        $this->actorId = $actorId;
    }

    /**
     * The member who started the change, or null when the engine did.
     * A note names this member, never whoever happens to be signed in.
     */
    public function getActorId(): ?int
    {
        return $this->actorId;
    }

    public function getPayout(): Payout
    {
        return $this->payout;
    }

    public static function getId(): string
    {
        return 'payout_paid';
    }
}
