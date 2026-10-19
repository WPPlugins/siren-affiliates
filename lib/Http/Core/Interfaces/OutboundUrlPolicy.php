<?php

namespace Siren\Http\Core\Interfaces;

/**
 * The platform's exceptions to the outbound URL rules.
 *
 * The rules themselves do not vary: https only, a public hostname, and a
 * public address. A development or test stack has no public receiver to send
 * to, so it may name hosts that are exempt.
 */
interface OutboundUrlPolicy
{
    /**
     * Hostnames that may be reached over plain http and at a private address.
     *
     * Lower case, exact match, no port. Empty in production.
     *
     * @return string[]
     */
    public function getDevAllowedHosts(): array;
}
