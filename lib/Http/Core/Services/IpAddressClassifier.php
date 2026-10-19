<?php

namespace Siren\Http\Core\Services;

/**
 * Says whether an IP address is on the public internet.
 *
 * Anything else is an address a customer's URL must never reach: this host,
 * the private network the platform runs in, the cloud metadata service, and
 * the ranges reserved for documentation, multicast and future use.
 *
 * An IPv6 address that carries an IPv4 address inside it (IPv4-mapped,
 * IPv4-compatible, NAT64, 6to4) is judged by the IPv4 address it carries, so
 * `::ffff:127.0.0.1` is loopback and not a new way around the list.
 */
class IpAddressClassifier
{
    /**
     * IPv4 ranges that are not public.
     *
     * @var array<int, array{0: string, 1: int}>
     */
    private const BLOCKED_V4 = [
        ['0.0.0.0', 8],          // "this network"
        ['10.0.0.0', 8],         // private
        ['100.64.0.0', 10],      // carrier-grade NAT
        ['127.0.0.0', 8],        // loopback
        ['169.254.0.0', 16],     // link-local, cloud metadata (169.254.169.254)
        ['172.16.0.0', 12],      // private
        ['192.0.0.0', 24],       // IETF protocol assignments
        ['192.0.2.0', 24],       // documentation
        ['192.88.99.0', 24],     // 6to4 relay anycast
        ['192.168.0.0', 16],     // private
        ['198.18.0.0', 15],      // benchmarking
        ['198.51.100.0', 24],    // documentation
        ['203.0.113.0', 24],     // documentation
        ['224.0.0.0', 4],        // multicast
        ['240.0.0.0', 4],        // reserved, broadcast
    ];

    /**
     * IPv6 ranges that are not public.
     *
     * @var array<int, array{0: string, 1: int}>
     */
    private const BLOCKED_V6 = [
        ['::', 128],             // unspecified
        ['::1', 128],            // loopback
        ['64:ff9b:1::', 48],     // local-use NAT64
        ['100::', 64],           // discard
        ['2001::', 23],          // IETF protocol assignments, Teredo
        ['2001:db8::', 32],      // documentation
        ['fc00::', 7],           // unique local, includes fd00:ec2::254 metadata
        ['fe80::', 10],          // link-local
        ['fec0::', 10],          // site-local (deprecated)
        ['ff00::', 8],           // multicast
    ];

    /**
     * IPv6 prefixes whose trailing 32 bits are an IPv4 address.
     *
     * @var array<int, array{0: string, 1: int}>
     */
    private const EMBEDS_V4_IN_LAST_32_BITS = [
        ['::ffff:0:0', 96],      // IPv4-mapped
        ['::', 96],              // IPv4-compatible (deprecated)
        ['64:ff9b::', 96],       // NAT64
        ['::ffff:0:0:0', 96],    // IPv4-translated (SIIT)
    ];

    /**
     * @param string $ip An IPv4 or IPv6 address, without brackets.
     * @return bool True only for a well-formed address on the public internet.
     */
    public function isPublic(string $ip): bool
    {
        $packed = @inet_pton($ip);

        if ($packed === false) {
            return false;
        }

        if (strlen($packed) === 4) {
            return !$this->inAny($packed, self::BLOCKED_V4);
        }

        // The loopback and unspecified addresses sit inside ::/96, so they are
        // tested first and never read as an embedded IPv4 address.
        if ($this->inAny($packed, self::BLOCKED_V6)) {
            return false;
        }

        if ($this->inAny($packed, self::EMBEDS_V4_IN_LAST_32_BITS)) {
            return !$this->inAny(substr($packed, 12, 4), self::BLOCKED_V4);
        }

        // 6to4 (2002::/16) carries the IPv4 address in bits 16 to 48.
        if ($this->inRange($packed, '2002::', 16)) {
            return !$this->inAny(substr($packed, 2, 4), self::BLOCKED_V4);
        }

        return true;
    }

    /**
     * @param string $ip
     * @return bool True for a well-formed IPv4 or IPv6 address.
     */
    public function isIp(string $ip): bool
    {
        return @inet_pton($ip) !== false;
    }

    /**
     * @param string $packed Binary address.
     * @param array<int, array{0: string, 1: int}> $ranges
     */
    private function inAny(string $packed, array $ranges): bool
    {
        foreach ($ranges as [$network, $bits]) {
            if ($this->inRange($packed, $network, $bits)) {
                return true;
            }
        }

        return false;
    }

    private function inRange(string $packed, string $network, int $bits): bool
    {
        $networkPacked = inet_pton($network);

        if ($networkPacked === false || strlen($networkPacked) !== strlen($packed)) {
            return false;
        }

        $wholeBytes = intdiv($bits, 8);
        $remainder = $bits % 8;

        if ($wholeBytes > 0 && strncmp($packed, $networkPacked, $wholeBytes) !== 0) {
            return false;
        }

        if ($remainder === 0) {
            return true;
        }

        $mask = (0xFF << (8 - $remainder)) & 0xFF;

        return (ord($packed[$wholeBytes]) & $mask) === (ord($networkPacked[$wholeBytes]) & $mask);
    }
}
