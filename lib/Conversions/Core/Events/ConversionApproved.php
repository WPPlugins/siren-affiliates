<?php

namespace Siren\Conversions\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Conversions\Core\Models\Conversion;

class ConversionApproved implements Event
{
    protected Conversion $conversion;
    protected readonly ?int $actorId;

    /**
     * @param Conversion $conversion The conversion that was approved.
     * @param int|null $actorId The member who approved it, or null when a rule or the engine did.
     */
    public function __construct(Conversion $conversion, ?int $actorId = null)
    {
        $this->conversion = $conversion;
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

    /**
     * @return Conversion
     */
    public function getConversion(): Conversion
    {
        return $this->conversion;
    }

    /**
     * Returns the unique event identifier for this conversion approval event.
     *
     * @return string The event identifier.
     */
    public static function getId(): string
    {
        return 'conversion_approved';
    }
}