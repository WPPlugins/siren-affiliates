<?php

namespace Siren\Fulfillments\Core\Models;

/**
 * Where one payout method stands in the current org, and for one
 * collaborator when one was asked about.
 *
 * A value object with no behaviour beyond {@see usable()}.
 */
final class PayoutMethodSetup
{
    /**
     * @param string $methodId The fulfillment method's id, such as `stripe` or `paypal`.
     * @param bool $offered Whether the org's plan includes the method. True for a method that needs no capability.
     * @param bool $orgConnected Whether the org has connected the method's provider (FulfillmentMethod::isAvailable).
     * @param bool|null $hasDestination Whether the collaborator has a destination for it.
     *        Null when no collaborator was asked about, when the method is not usable, or when the read failed.
     * @param bool $destinationReadable False only when reading the collaborator's destination failed.
     */
    public function __construct(
        public readonly string $methodId,
        public readonly bool $offered,
        public readonly bool $orgConnected,
        public readonly ?bool $hasDestination = null,
        public readonly bool $destinationReadable = true
    ) {
    }

    /** Whether the org can pay through this method now: in the plan and connected. */
    public function usable(): bool
    {
        return $this->offered && $this->orgConnected;
    }
}
