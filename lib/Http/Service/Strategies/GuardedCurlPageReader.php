<?php

namespace Siren\Http\Service\Strategies;

use Siren\Http\Core\Exceptions\UnsafeUrlException;
use Siren\Http\Core\Interfaces\OutboundPageReader;
use Siren\Http\Core\Models\OutboundPage;
use Siren\Http\Core\Models\OutboundTarget;
use Siren\Http\Core\Services\OutboundUrlGuard;

/**
 * Reads a public page with cURL, under the same rules as
 * {@see GuardedCurlHttpClient}.
 *
 * The connection is pinned to the address the guard checked, https only,
 * with no proxy and short timeouts. cURL never follows a redirect itself.
 * This reader follows up to {@see self::MAX_REDIRECTS} of them, and checks
 * each new address with the guard first, so a redirect can never lead
 * inside the platform. The transfer stops once the page passes
 * {@see self::MAX_BODY_BYTES}, and what arrived by then is kept.
 */
class GuardedCurlPageReader implements OutboundPageReader
{
    public const MAX_REDIRECTS = 3;
    public const MAX_BODY_BYTES = 262144;
    public const CONNECT_TIMEOUT_SECONDS = 3;
    public const TOTAL_TIMEOUT_SECONDS = 8;

    public function __construct(private readonly OutboundUrlGuard $guard)
    {
    }

    /** @inheritDoc */
    public function read(string $url): OutboundPage
    {
        for ($hop = 0; $hop <= self::MAX_REDIRECTS; $hop++) {
            $target = $this->guard->resolveTarget($url);
            [$status, $location, $body, $error, $headers] = $this->fetch($target);

            if ($error !== null) {
                return new OutboundPage(null, $url, '', $error);
            }

            if ($status >= 300 && $status < 400 && $location !== null) {
                $url = self::resolveLocation($url, $location);

                continue;
            }

            return new OutboundPage($status, $url, $body, null, $headers);
        }

        return new OutboundPage(null, $url, '', 'The page redirected too many times.');
    }

    /**
     * @return array{0: int, 1: string|null, 2: string, 3: string|null, 4: array<string, string>} Status, Location header, body, error, headers by lowercase name.
     */
    protected function fetch(OutboundTarget $target): array
    {
        $body = '';
        $location = null;
        $headers = [];
        $tooLarge = false;
        $protocols = $target->getScheme() === 'https' ? CURLPROTO_HTTPS : CURLPROTO_HTTP;
        $address = $target->isIpv6() ? '[' . $target->getAddress() . ']' : $target->getAddress();

        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL => $target->getUrl(),
            CURLOPT_HTTPGET => true,
            CURLOPT_HTTPHEADER => ['Accept: text/html'],
            CURLOPT_PROTOCOLS => $protocols,
            CURLOPT_REDIR_PROTOCOLS => $protocols,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_MAXREDIRS => 0,
            CURLOPT_RESOLVE => [$target->getHost() . ':' . $target->getPort() . ':' . $address],
            CURLOPT_PROXY => '',
            CURLOPT_CONNECTTIMEOUT => self::CONNECT_TIMEOUT_SECONDS,
            CURLOPT_TIMEOUT => self::TOTAL_TIMEOUT_SECONDS,
            CURLOPT_NOSIGNAL => true,
            CURLOPT_HEADER => false,
            CURLOPT_ENCODING => '',
            CURLOPT_HEADERFUNCTION => function ($handle, string $line) use (&$location, &$headers): int {
                if (stripos($line, 'location:') === 0) {
                    $location = trim(substr($line, 9));
                }

                if (stripos($line, 'HTTP/') === 0) {
                    // A new response's headers, such as after a 100 Continue.
                    $headers = [];
                } elseif (str_contains($line, ':') && count($headers) < 64) {
                    [$name, $value] = explode(':', $line, 2);
                    $name = strtolower(trim($name));
                    $value = trim($value);
                    $headers[$name] = isset($headers[$name]) ? $headers[$name] . ', ' . $value : $value;
                }

                return strlen($line);
            },
            CURLOPT_WRITEFUNCTION => function ($handle, string $chunk) use (&$body, &$tooLarge): int {
                $room = self::MAX_BODY_BYTES - strlen($body);
                $body .= substr($chunk, 0, max(0, $room));

                if (strlen($chunk) > $room) {
                    $tooLarge = true;

                    return 0;
                }

                return strlen($chunk);
            },
        ]);

        curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $errorNumber = curl_errno($ch);
        $connectedTo = (string) curl_getinfo($ch, CURLINFO_PRIMARY_IP);
        curl_close($ch);

        if ($connectedTo !== '' && @inet_pton($connectedTo) !== @inet_pton($target->getAddress())) {
            return [0, null, '', 'The connection did not reach the checked address.', []];
        }

        if ($errorNumber !== 0 && !($tooLarge && $status > 0)) {
            return [0, null, '', $errorNumber === 28 ? 'The request timed out.' : 'The page could not be reached.', []];
        }

        if ($status === 0) {
            return [0, null, '', 'No HTTP response was received.', []];
        }

        return [$status, $location !== '' ? $location : null, $body, null, $headers];
    }

    /**
     * An absolute URL for a redirect's Location, which may be relative to the page.
     *
     * @throws UnsafeUrlException When the Location cannot be read as a URL.
     */
    public static function resolveLocation(string $from, string $location): string
    {
        if (preg_match('#^[a-z][a-z0-9+.-]*://#i', $location) === 1) {
            return $location;
        }

        $parts = parse_url($from);

        if (!is_array($parts) || !isset($parts['scheme'], $parts['host'])) {
            throw new UnsafeUrlException('The page redirected to an address that could not be read.');
        }

        $origin = $parts['scheme'] . '://' . $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '');

        if (str_starts_with($location, '//')) {
            return $parts['scheme'] . ':' . $location;
        }

        if (str_starts_with($location, '/')) {
            return $origin . $location;
        }

        $path = $parts['path'] ?? '/';
        $dir = substr($path, 0, (int) strrpos($path, '/') + 1);

        return $origin . ($dir === '' ? '/' : $dir) . $location;
    }
}
