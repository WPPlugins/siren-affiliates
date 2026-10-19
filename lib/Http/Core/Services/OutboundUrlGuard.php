<?php

namespace Siren\Http\Core\Services;

use Siren\Http\Core\Exceptions\UnresolvableHostException;
use Siren\Http\Core\Exceptions\UnsafeUrlException;
use Siren\Http\Core\Interfaces\HostResolver;
use Siren\Http\Core\Interfaces\OutboundUrlPolicy;
use Siren\Http\Core\Models\OutboundTarget;

/**
 * Decides whether the platform may send a request to a URL a customer typed.
 *
 * Two checks, used at two moments:
 *
 *  - {@see assertAcceptable()} reads the URL only. It runs when the URL is
 *    saved and whenever a stored URL is shown, and it does no network work,
 *    so it is safe on a request path.
 *  - {@see resolveTarget()} also looks the host up and judges every address it
 *    points at. It runs each time a request is about to be sent, because a
 *    name that was public when it was saved can point somewhere private
 *    later. It returns the one address the connection must be pinned to, so
 *    a second lookup cannot give a different answer.
 *
 * The rules: https, a real public hostname, no credentials in the URL, a
 * length a database column and a log line can hold, and no address that is
 * loopback, private, link-local, carrier-grade NAT, multicast, reserved or a
 * cloud metadata service, for IPv4 and IPv6 alike.
 *
 * Hosts the platform policy names as development hosts are exempt from the
 * https and private-address rules, and from nothing else.
 */
class OutboundUrlGuard
{
    public const MAX_URL_LENGTH = 2048;

    /**
     * Name endings that never belong to a public receiver. They resolve
     * inside a private network, or only on the machine that asks.
     */
    private const INTERNAL_SUFFIXES = [
        'localhost',
        'local',
        'localdomain',
        'internal',
        'intranet',
        'lan',
        'home',
        'corp',
        'home.arpa',
        'test',
        'invalid',
        'example',
        'onion',
    ];

    public function __construct(
        private readonly OutboundUrlPolicy $policy,
        private readonly HostResolver $resolver,
        private readonly IpAddressClassifier $addresses
    ) {
    }

    /**
     * Checks the URL as written, with no network work.
     *
     * @param string $url
     * @return void
     * @throws UnsafeUrlException With a message fit to show the customer.
     */
    public function assertAcceptable(string $url): void
    {
        $this->parse($url);
    }

    /**
     * The reason a URL is not acceptable, or null when it is.
     *
     * For callers that show a stored URL's state and must not throw.
     */
    public function describeProblem(string $url): ?string
    {
        try {
            $this->parse($url);
        } catch (UnsafeUrlException $e) {
            return $e->getMessage();
        }

        return null;
    }

    /**
     * Checks the URL and the addresses its host points at right now.
     *
     * @param string $url
     * @return OutboundTarget The checked URL and the address to connect to.
     * @throws UnresolvableHostException When the host resolves to nothing. A later attempt may succeed.
     * @throws UnsafeUrlException When the URL, or any address the host resolves to, is not allowed.
     */
    public function resolveTarget(string $url): OutboundTarget
    {
        $parts = $this->parse($url);
        $host = $parts['host'];
        $devHost = $this->isDevHost($host);

        if ($this->addresses->isIp($host)) {
            // parse() already judged an IP literal.
            return new OutboundTarget($parts['url'], $parts['scheme'], $host, $parts['port'], $host);
        }

        $resolved = array_values(array_unique($this->resolver->resolve($host)));

        if ($resolved === []) {
            throw new UnresolvableHostException('The host name in the URL could not be found.');
        }

        if (!$devHost) {
            // One private address among several public ones is enough to
            // refuse. A name that answers with both is how a lookup is made
            // to pass the check and then connect somewhere else.
            foreach ($resolved as $address) {
                if (!$this->addresses->isPublic($address)) {
                    throw new UnsafeUrlException(
                        'The URL points at a private or reserved network address, which is not allowed.'
                    );
                }
            }
        }

        return new OutboundTarget($parts['url'], $parts['scheme'], $host, $parts['port'], $this->preferIpv4($resolved));
    }

    /**
     * @return array{url: string, scheme: string, host: string, port: int}
     * @throws UnsafeUrlException
     */
    private function parse(string $url): array
    {
        if ($url === '') {
            throw new UnsafeUrlException('A URL is required.');
        }

        if (strlen($url) > self::MAX_URL_LENGTH) {
            throw new UnsafeUrlException(\esc_html('The URL is too long. Use ' . self::MAX_URL_LENGTH . ' characters or fewer.'));
        }

        // Printable ASCII only, and no backslash. Parsers disagree about what
        // a space, a control character or a backslash means inside a URL, and
        // a URL two parsers read differently can pass a check and then go
        // somewhere else.
        if (preg_match('/[^\x21-\x7E]|\\\\/', $url) === 1) {
            throw new UnsafeUrlException(
                'The URL contains a space or a character that is not allowed. Encode it first.'
            );
        }

        if (preg_match('#^([a-zA-Z][a-zA-Z0-9+.\-]*)://([^/?\#]*)#', $url, $match) !== 1) {
            throw new UnsafeUrlException('Enter a full URL that starts with https://');
        }

        $scheme = strtolower($match[1]);
        $authority = $match[2];

        if (!in_array($scheme, ['https', 'http'], true)) {
            throw new UnsafeUrlException('The URL must start with https://');
        }

        if (str_contains($authority, '@')) {
            throw new UnsafeUrlException('The URL must not contain a user name or password.');
        }

        $parts = parse_url($url);

        if ($parts === false || !isset($parts['host']) || $parts['host'] === '') {
            throw new UnsafeUrlException('The URL does not name a host.');
        }

        if (isset($parts['user']) || isset($parts['pass'])) {
            throw new UnsafeUrlException('The URL must not contain a user name or password.');
        }

        $host = $this->normalizeHost($parts['host']);
        $devHost = $this->isDevHost($host);

        if ($scheme !== 'https' && !$devHost) {
            throw new UnsafeUrlException('The URL must start with https://');
        }

        $port = isset($parts['port']) ? (int) $parts['port'] : ($scheme === 'https' ? 443 : 80);

        // parse_url() already refuses a port above 65535.
        if ($port < 1) {
            throw new UnsafeUrlException('The port in the URL is not valid.');
        }

        if ($this->addresses->isIp($host)) {
            if (!$devHost && !$this->addresses->isPublic($host)) {
                throw new UnsafeUrlException(
                    'The URL points at a private or reserved network address, which is not allowed.'
                );
            }
        } elseif (!$devHost) {
            $this->assertPublicHostname($host);
        }

        $rebuiltHost = str_contains($host, ':') ? '[' . $host . ']' : $host;
        $rebuilt = $scheme . '://' . $rebuiltHost
            . (isset($parts['port']) ? ':' . $port : '')
            . ($parts['path'] ?? '/')
            . (isset($parts['query']) ? '?' . $parts['query'] : '');

        return ['url' => $rebuilt, 'scheme' => $scheme, 'host' => $host, 'port' => $port];
    }

    /** Lower case, no IPv6 brackets, no trailing dot. */
    private function normalizeHost(string $host): string
    {
        $host = strtolower($host);

        if (str_starts_with($host, '[') && str_ends_with($host, ']')) {
            $host = substr($host, 1, -1);
        }

        return rtrim($host, '.');
    }

    /**
     * @throws UnsafeUrlException
     */
    private function assertPublicHostname(string $host): void
    {
        if ($host === '' || strlen($host) > 253) {
            throw new UnsafeUrlException('The host name in the URL is not valid.');
        }

        $labels = explode('.', $host);

        foreach ($labels as $label) {
            if (preg_match('/^[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?$/', $label) !== 1) {
                throw new UnsafeUrlException(
                    'The host name in the URL is not valid. Use letters, digits, hyphens and dots only.'
                );
            }
        }

        // A single label ("redis", "localhost") only resolves on a private
        // network. A name whose last label is a number is an IP address in
        // one of the short or hex forms some resolvers still accept.
        $last = end($labels);

        if (count($labels) < 2 || preg_match('/^(\d+|0x[0-9a-f]*)$/', $last) === 1) {
            throw new UnsafeUrlException('The URL must use a public host name, such as hooks.example.com.');
        }

        foreach (self::INTERNAL_SUFFIXES as $suffix) {
            if ($host === $suffix || str_ends_with($host, '.' . $suffix)) {
                throw new UnsafeUrlException('The URL must use a public host name, such as hooks.example.com.');
            }
        }
    }

    private function isDevHost(string $host): bool
    {
        foreach ($this->policy->getDevAllowedHosts() as $allowed) {
            if ($host === strtolower(trim($allowed)) && $host !== '') {
                return true;
            }
        }

        return false;
    }

    /**
     * @param non-empty-array<int, string> $addresses
     */
    private function preferIpv4(array $addresses): string
    {
        foreach ($addresses as $address) {
            if (!str_contains($address, ':')) {
                return $address;
            }
        }

        return $addresses[0];
    }
}
