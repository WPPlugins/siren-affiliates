<?php

namespace Siren\Http\Core\Interfaces;

/**
 * Looks up the addresses a hostname points at right now.
 */
interface HostResolver
{
    /**
     * @param string $host A hostname, never an IP literal.
     * @return string[] Every IPv4 and IPv6 address found. Empty when the name does not resolve.
     */
    public function resolve(string $host): array;
}
