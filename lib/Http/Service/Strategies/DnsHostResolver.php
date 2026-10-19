<?php

namespace Siren\Http\Service\Strategies;

use Siren\Http\Core\Interfaces\HostResolver;

/**
 * Resolves a hostname with the system resolver.
 *
 * IPv4 goes through gethostbynamel(), which reads the hosts file as well as
 * DNS, the same sources cURL would use. When the name has an IPv4 address the
 * connection is pinned to it, so IPv6 is never used and is not looked up. A
 * name with no IPv4 address is looked up once more for AAAA records.
 */
class DnsHostResolver implements HostResolver
{
    /** @inheritDoc */
    public function resolve(string $host): array
    {
        $v4 = @gethostbynamel($host);

        if (is_array($v4) && $v4 !== []) {
            return array_values(array_unique($v4));
        }

        $addresses = [];
        $records = @dns_get_record($host, DNS_AAAA);

        if (is_array($records)) {
            foreach ($records as $record) {
                if (isset($record['ipv6']) && is_string($record['ipv6'])) {
                    $addresses[] = $record['ipv6'];
                }
            }
        }

        return array_values(array_unique($addresses));
    }
}
