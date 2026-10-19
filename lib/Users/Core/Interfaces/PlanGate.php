<?php

namespace Siren\Users\Core\Interfaces;

use Siren\Vendor\PHPNomad\Rest\Interfaces\Middleware;

/**
 * Asks whether the plan in force includes a capability.
 *
 * Core code that belongs to a paid plan depends on this instead of reaching
 * into the Service layer for the tier ladder. It is the Core-facing side of
 * the gates every other route uses, not a second set: the yes or no comes
 * from {@see \Siren\Users\Core\Interfaces\EntitlementTokenProvider} and
 * {@see \Siren\Users\Service\Services\CapabilityService}, and the
 * middleware is the one {@see \Siren\Users\Service\Middleware\RequiresCapabilityMiddlewareFactory::forCapability()}
 * builds.
 *
 * An unrestricted session (no entitlement authority) is allowed everything.
 *
 * @see \Siren\Users\Core\Enums\Capabilities
 * @see \Siren\Users\Service\Services\PlanGateService
 */
interface PlanGate
{
    /**
     * Whether the plan in force includes the capability.
     *
     * @param string $capability A granular capability slug.
     */
    public function allows(string $capability): bool;

    /**
     * Middleware that refuses a request whose plan lacks the capability.
     *
     * @param string $capability A granular capability slug.
     */
    public function middlewareFor(string $capability): Middleware;
}
