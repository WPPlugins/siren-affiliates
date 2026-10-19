<?php

namespace Siren\Http\Service\Strategies;

use Siren\Http\Core\Interfaces\OutboundHttpClient;
use Siren\Http\Core\Models\OutboundResult;
use Siren\Http\Core\Models\OutboundTarget;
use Siren\Http\Core\Services\OutboundUrlGuard;

/**
 * Sends a request to a customer's URL with cURL, under the outbound rules.
 *
 * What keeps a customer's URL from reaching inside the platform:
 *
 *  - The guard checks the URL and every address its host resolves to.
 *  - The connection is pinned to the one address the guard returned, so cURL
 *    does not resolve the name a second time and cannot get another answer.
 *  - cURL may speak https only (http for a development host), on the first
 *    request and on any redirect. file://, gopher:// and the rest are refused
 *    by cURL itself, whatever the URL check let through.
 *  - Redirects are never followed. A public endpoint that answers "go to
 *    http://127.0.0.1/" gets recorded as a 3xx and nothing more.
 *  - No proxy is used, because a proxy would resolve the name itself.
 *  - Short connect and total timeouts, and the transfer stops once the
 *    response passes a size cap. Only a short excerpt of the body is kept.
 */
class GuardedCurlHttpClient implements OutboundHttpClient
{
    public const CONNECT_TIMEOUT_SECONDS = 3;
    public const TOTAL_TIMEOUT_SECONDS = 8;
    public const MAX_RESPONSE_BYTES = 65536;
    public const EXCERPT_BYTES = 200;

    public function __construct(private readonly OutboundUrlGuard $guard)
    {
    }

    /** @inheritDoc */
    public function post(string $url, string $body, array $headers = []): OutboundResult
    {
        $target = $this->guard->resolveTarget($url);
        $started = microtime(true);

        $excerpt = '';
        $received = 0;
        $tooLarge = false;

        $ch = curl_init();
        curl_setopt_array($ch, $this->buildOptions($target, $body, $headers) + [
            CURLOPT_WRITEFUNCTION => function ($handle, string $chunk) use (&$excerpt, &$received, &$tooLarge): int {
                $received += strlen($chunk);

                if (strlen($excerpt) < self::EXCERPT_BYTES) {
                    $excerpt .= substr($chunk, 0, self::EXCERPT_BYTES - strlen($excerpt));
                }

                if ($received > self::MAX_RESPONSE_BYTES) {
                    $tooLarge = true;

                    // Any return other than the chunk length stops the transfer.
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

        $durationMs = (int) round((microtime(true) - $started) * 1000);

        // Belt and braces for the pin: a response from any other address is
        // thrown away unread.
        if ($connectedTo !== '' && !$this->sameAddress($connectedTo, $target->getAddress())) {
            return new OutboundResult(null, '', 'The connection did not reach the checked address.', $durationMs);
        }

        // Stopping an oversized response is our doing, not a transport
        // failure. The status line had already arrived.
        if ($errorNumber !== 0 && !($tooLarge && $status > 0)) {
            return new OutboundResult(null, '', $this->describeError($errorNumber), $durationMs);
        }

        if ($status === 0) {
            return new OutboundResult(null, '', 'No HTTP response was received.', $durationMs);
        }

        return new OutboundResult($status, self::printableExcerpt($excerpt), null, $durationMs);
    }

    /**
     * Keeps an excerpt short and printable. Control characters would break a
     * log line or a table cell, and a body that is not text is not worth
     * showing.
     */
    public static function printableExcerpt(string $body): string
    {
        $body = substr($body, 0, self::EXCERPT_BYTES);

        if (function_exists('mb_scrub')) {
            $body = mb_scrub($body, 'UTF-8');
        }

        $body = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $body) ?? '';

        return trim($body);
    }

    /**
     * @param array<string, string> $headers
     * @return array<int, mixed>
     */
    protected function buildOptions(OutboundTarget $target, string $body, array $headers): array
    {
        $protocols = $target->getScheme() === 'https' ? CURLPROTO_HTTPS : CURLPROTO_HTTP;

        $headerLines = [];
        foreach ($headers as $name => $value) {
            // A header value never carries a line break. One would let a
            // caller's data add headers of its own.
            $headerLines[] = $name . ': ' . str_replace(["\r", "\n"], '', (string) $value);
        }

        $address = $target->isIpv6() ? '[' . $target->getAddress() . ']' : $target->getAddress();

        return [
            CURLOPT_URL => $target->getUrl(),
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_HTTPHEADER => $headerLines,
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
        ];
    }

    private function sameAddress(string $a, string $b): bool
    {
        $packedA = @inet_pton($a);
        $packedB = @inet_pton($b);

        return $packedA !== false && $packedA === $packedB;
    }

    /**
     * cURL error numbers: 1 unsupported protocol, 6 could not resolve, 7 could
     * not connect, 28 timed out, 35, 51 and 60 TLS failures.
     */
    private function describeError(int $errorNumber): string
    {
        // cURL's own text can name the address it tried. The customer gets
        // the kind of failure, which is all they can act on.
        return match ($errorNumber) {
            28 => 'The request timed out.',
            6 => 'The host name could not be found.',
            7 => 'Could not connect to the host.',
            1 => 'The URL scheme is not allowed.',
            35, 51, 60 => 'The TLS connection could not be verified.',
            default => 'The request failed (cURL error ' . $errorNumber . ').',
        };
    }
}
