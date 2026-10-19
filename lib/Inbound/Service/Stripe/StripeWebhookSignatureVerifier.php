<?php

namespace Siren\Inbound\Service\Stripe;

/**
 * Verifies timestamped-HMAC webhook signatures natively (no vendor SDK).
 *
 * Stripe signs each delivery with a `Stripe-Signature` header of the form
 * `t={timestamp},v1={hexSignature}[,v1={...},v0={...}]`, where each v1 signature
 * is `hash_hmac('sha256', "{t}.{rawBody}", endpointSecret)`. Paddle uses the
 * same family with a different element grammar (`ts`/`h1`, `;`-separated). The
 * grammar is parameterized so both are expressible; the Stripe grammar is the
 * default, which keeps the historical call sites (and their tests) unchanged.
 *
 * Verification:
 * 1. Parse the timestamp and all signatures from the header.
 * 2. Reject timestamps outside the tolerance window (default 5 minutes)
 *    to prevent replay attacks.
 * 3. Recompute the expected signature over "{t}.{rawBody}" and compare
 *    against every candidate with hash_equals() (constant time).
 *
 * @see https://docs.stripe.com/webhooks/signature
 * @see \Siren\Inbound\Service\Signature\TimestampedHmacSignatureVerifier
 *      The recipe-driven wrapper that adapts this primitive to a SignatureScheme.
 */
class StripeWebhookSignatureVerifier
{
    public const DEFAULT_TOLERANCE = 300;

    /**
     * Verifies a timestamped-HMAC webhook signature.
     *
     * @param string $payload The raw request body, exactly as received.
     * @param string $signatureHeader The signature header value.
     * @param string $secret The endpoint signing secret (whsec_...).
     * @param int $tolerance Maximum allowed clock skew in seconds.
     * @param int|null $now Current unix timestamp override (for tests). Defaults to time().
     * @param string $timestampKey The timestamp element key (Stripe 't', Paddle 'ts').
     * @param string $signatureKey The signature element key (Stripe 'v1', Paddle 'h1').
     * @param string $elementSeparator The element separator (Stripe ',', Paddle ';').
     * @return bool True when the signature is valid and fresh.
     */
    public function verify(
        string $payload,
        string $signatureHeader,
        string $secret,
        int    $tolerance = self::DEFAULT_TOLERANCE,
        ?int   $now = null,
        string $timestampKey = 't',
        string $signatureKey = 'v1',
        string $elementSeparator = ','
    ): bool {
        if ($secret === '' || $signatureHeader === '') {
            return false;
        }

        [$timestamp, $signatures] = $this->parseHeader($signatureHeader, $timestampKey, $signatureKey, $elementSeparator);

        if ($timestamp === null || empty($signatures)) {
            return false;
        }

        $now = $now ?? time();

        if (abs($now - $timestamp) > $tolerance) {
            return false;
        }

        $expected = hash_hmac('sha256', $timestamp . '.' . $payload, $secret);

        foreach ($signatures as $candidate) {
            if (hash_equals($expected, $candidate)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Parses a timestamped-HMAC header into its timestamp and signatures.
     *
     * @param string $header The raw header value.
     * @param string $timestampKey The timestamp element key.
     * @param string $signatureKey The signature element key.
     * @param string $elementSeparator The separator between header elements.
     * @return array{0: int|null, 1: string[]} Timestamp (or null) and the list of signatures.
     */
    protected function parseHeader(
        string $header,
        string $timestampKey,
        string $signatureKey,
        string $elementSeparator
    ): array {
        $timestamp = null;
        $signatures = [];

        if ($elementSeparator === '') {
            $elementSeparator = ',';
        }

        foreach (explode($elementSeparator, $header) as $element) {
            $parts = explode('=', trim($element), 2);

            if (count($parts) !== 2) {
                continue;
            }

            [$key, $value] = $parts;

            if ($key === $timestampKey && ctype_digit($value)) {
                $timestamp = (int) $value;
            }

            if ($key === $signatureKey && $value !== '' && ctype_xdigit($value)) {
                $signatures[] = strtolower($value);
            }
        }

        return [$timestamp, $signatures];
    }
}
