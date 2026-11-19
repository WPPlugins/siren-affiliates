<?php

namespace Siren\Fulfillments\Core\Models;

use Siren\Fulfillments\Core\Enums\PayoutSetupStates;

/**
 * Where payouts stand in the current org: one entry per payout method a
 * collaborator sets up, and for one collaborator when one was asked about.
 *
 * Read by {@see \Siren\Fulfillments\Service\Services\PayoutSetupReader}. Each
 * consumer shows its own part of it:
 *
 * - The "My organizations" table shows {@see state()}.
 * - The profile's payout cards show a card for each method the plan offers
 *   ({@see offers()}), and show both when the plan could not be read, as the
 *   Stripe and PayPal routes allow both then.
 * - The connected store's payout destinations route shows `offered` as
 *   `available` and `orgConnected` as `payoutsEnabled`, then adds the PayPal
 *   email and Stripe's live account status, which only it reads. When the
 *   plan could not be read it answers its logged 500, so a store never mistakes
 *   an outage for a plan that leaves a method out.
 */
final class PayoutSetup
{
    /**
     * @param list<PayoutMethodSetup> $methods One per registered method that needs a collaborator's destination.
     * @param bool $planReadable False when the org's plan could not be read. No method is offered then, and every consumer checks this flag before it trusts {@see offers()}.
     */
    public function __construct(
        public readonly array $methods,
        public readonly bool $planReadable = true
    ) {
    }

    /** The entry for one method, or null when no such method is registered. */
    public function method(string $methodId): ?PayoutMethodSetup
    {
        foreach ($this->methods as $method) {
            if ($method->methodId === $methodId) {
                return $method;
            }
        }

        return null;
    }

    /** Whether the org's plan includes the method. False for a method that is not registered. */
    public function offers(string $methodId): bool
    {
        return $this->method($methodId)->offered ?? false;
    }

    /**
     * The collaborator's state, in this order:
     *
     * 1. Connected when any usable method has a destination. A failed read
     *    for another method does not change that, since they can be paid.
     * 2. Unknown when the plan could not be read, or a usable method's
     *    destination could not be read.
     * 3. NeedsSetup when at least one method is usable.
     * 4. NotOffered otherwise.
     *
     * @return string One of {@see PayoutSetupStates}.
     */
    public function state(): string
    {
        $usable = array_filter($this->methods, static fn (PayoutMethodSetup $method): bool => $method->usable());

        foreach ($usable as $method) {
            if ($method->hasDestination === true) {
                return PayoutSetupStates::Connected;
            }
        }

        if (!$this->planReadable) {
            return PayoutSetupStates::Unknown;
        }

        foreach ($usable as $method) {
            if (!$method->destinationReadable) {
                return PayoutSetupStates::Unknown;
            }
        }

        return $usable ? PayoutSetupStates::NeedsSetup : PayoutSetupStates::NotOffered;
    }
}
