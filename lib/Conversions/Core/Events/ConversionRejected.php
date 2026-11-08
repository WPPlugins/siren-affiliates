<?php

namespace Siren\Conversions\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Conversions\Core\Models\Conversion;

class ConversionRejected implements Event
{
    protected Conversion $conversion;
    protected readonly bool $afterRefund;
    protected readonly ?int $actorId;

    /**
     * @param Conversion $conversion The conversion that was rejected.
     * @param bool $afterRefund True when a refund cancelled it, false when a person or a rule rejected it.
     * @param int|null $actorId The member who rejected it, or null when the engine did.
     */
    public function __construct(Conversion $conversion, bool $afterRefund = false, ?int $actorId = null)
    {
        $this->actorId = $actorId;
        $this->conversion = $conversion;
        $this->afterRefund = $afterRefund;
    }


    /**
     * The member who started the change, or null when the engine did.
     * A note names this member, never whoever happens to be signed in.
     */
    public function getActorId(): ?int
    {
        return $this->actorId;
    }

    /**
     * Whether a refund of the order cancelled this conversion.
     */
    public function isAfterRefund(): bool
    {
        return $this->afterRefund;
    }

    /**
     * @return Conversion
     */
    public function getConversion(): Conversion
    {
        return $this->conversion;
    }

    /**
     * Returns the unique event identifier for this conversion rejection event.
     *
     * @return string The event identifier.
     */
    public static function getId(): string
    {
        return 'conversion_rejected';
    }
}