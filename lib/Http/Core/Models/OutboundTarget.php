<?php

namespace Siren\Http\Core\Models;

/**
 * A customer URL that passed every outbound rule, with the one address the
 * request must connect to.
 */
final class OutboundTarget
{
    public function __construct(
        private readonly string $url,
        private readonly string $scheme,
        private readonly string $host,
        private readonly int $port,
        private readonly string $address
    ) {
    }

    /** The URL rebuilt from its checked parts, without credentials or fragment. */
    public function getUrl(): string
    {
        return $this->url;
    }

    public function getScheme(): string
    {
        return $this->scheme;
    }

    public function getHost(): string
    {
        return $this->host;
    }

    public function getPort(): int
    {
        return $this->port;
    }

    /** The checked IPv4 or IPv6 address. The connection is pinned to it. */
    public function getAddress(): string
    {
        return $this->address;
    }

    public function isIpv6(): bool
    {
        return str_contains($this->address, ':');
    }
}
