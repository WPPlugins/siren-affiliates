<?php

namespace Siren\Users\Service\Services;

use Siren\Vendor\PHPNomad\Rest\Interfaces\Middleware;
use Siren\Users\Core\Interfaces\EntitlementTokenProvider;
use Siren\Users\Core\Interfaces\PlanGate;
use Siren\Users\Service\Middleware\RequiresCapabilityMiddlewareFactory;

/**
 * The plan gate, answered from the entitlement tokens each platform reports.
 *
 * On the SaaS the tokens come from the signed-in org's session. On WordPress
 * they come from the tier the build represents. Either way a null token list
 * is an unrestricted session and is allowed everything.
 *
 * @see \Siren\Users\Core\Interfaces\EntitlementTokenProvider
 * @see \Siren\Users\Service\Services\CapabilityService
 */
class PlanGateService implements PlanGate
{
    public function __construct(
        protected EntitlementTokenProvider $entitlements,
        protected CapabilityService $capabilities,
        protected RequiresCapabilityMiddlewareFactory $middleware
    ) {
    }

    /** @inheritDoc */
    public function allows(string $capability): bool
    {
        return $this->capabilities->grants($this->entitlements->getEntitlements(), $capability);
    }

    /** @inheritDoc */
    public function middlewareFor(string $capability): Middleware
    {
        return $this->middleware->forCapability($capability);
    }
}
