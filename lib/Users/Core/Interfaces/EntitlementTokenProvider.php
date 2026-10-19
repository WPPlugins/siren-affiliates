<?php

namespace Siren\Users\Core\Interfaces;

/**
 * Reports the entitlement tokens in force for the current request.
 *
 * A token is either a coarse tier token ('essentials'/'plus'/'pro') or a
 * granular capability slug; {@see \Siren\Users\Service\Services\CapabilityService}
 * normalises both shapes, so callers only ever ask about a granular
 * capability.
 *
 * Platforms answer this from different sources — WordPress from the tier the
 * build itself represents, the SaaS from the signed-in org's entitlements — so
 * gating code depends on this interface instead of reading a platform global
 * or inspecting which classes happen to be packaged.
 *
 * Null means the request carries no capability truth, which is unrestricted.
 * That preserves the pre-capability behaviour for development, tests, and any
 * environment with no entitlement authority configured.
 *
 * @see \Siren\Users\Core\Interfaces\HasCapabilities
 */
interface EntitlementTokenProvider
{
    /**
     * @return string[]|null Entitlement tokens, or null when unrestricted.
     */
    public function getEntitlements(): ?array;
}
