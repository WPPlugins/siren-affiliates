<?php

namespace Siren\Users\Core\Interfaces;

/**
 * A resolved auth session that carries a capability set.
 *
 * Implemented by the platform's auth user (the SaaS AuthUser) so shared domain
 * code can gate on capabilities without depending on the platform. A gate
 * resolves the current user and, if it is a HasCapabilities, consults its
 * entitlement tokens through {@see \Siren\Users\Service\Services\CapabilityService};
 * a user that is not a HasCapabilities (e.g. the WordPress single-tenant user)
 * has no capability concept and is never gated.
 *
 * @see \Siren\Users\Service\Services\CapabilityService
 */
interface HasCapabilities
{
    /**
     * The raw entitlement tokens granted to this session.
     *
     * Returns null when the session carries no capability truth — no
     * authoritative entitlement authority was configured — in which case the
     * session is treated as unrestricted, exactly as it behaved before the
     * capability layer existed. An empty array means an authoritative source
     * granted no capabilities.
     *
     * @return string[]|null
     */
    public function getEntitlements(): ?array;
}
