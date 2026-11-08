<?php

namespace Siren\Fulfillments\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Fulfillments\Core\Models\Fulfillment;

class FulfillmentStatusChanged implements Event
{
    protected Fulfillment $fulfillment;
    protected string $newStatus;
    protected readonly ?string $previousStatus;
    protected readonly ?int $actorId;

    public function __construct(Fulfillment $fulfillment, string $newStatus, ?string $previousStatus = null, ?int $actorId = null)
    {
        $this->actorId = $actorId;
        $this->fulfillment = $fulfillment;
        $this->newStatus = $newStatus;
        $this->previousStatus = $previousStatus;
    }

    public function getFulfillment(): Fulfillment
    {
        return $this->fulfillment;
    }

    public function getNewStatus(): string
    {
        return $this->newStatus;
    }

    /**
     * The status before the change, or null when it was not known.
     */
    public function getPreviousStatus(): ?string
    {
        return $this->previousStatus;
    }

    /**
     * The member who started the change, or null when the engine did.
     * A note names this member, never whoever happens to be signed in.
     */
    public function getActorId(): ?int
    {
        return $this->actorId;
    }

    public static function getId(): string
    {
        return 'fulfillment_status_changed';
    }
}
