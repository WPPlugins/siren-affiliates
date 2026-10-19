<?php

namespace Siren\Inbound\Core\Models;

/**
 * Declares how an inbound source authenticates its webhook deliveries.
 *
 * A signature scheme is pure data: it names the verification kind and carries
 * every parameter that kind needs (header, algorithm, encoding, element
 * grammar, tolerance). {@see \Siren\Inbound\Service\Signature\SignatureVerifierFactory}
 * turns a scheme into the concrete verifier, and each verifier reads the fields
 * relevant to it. Building the three families out of this one object is what
 * lets a new integration express its signature scheme as recipe config rather
 * than a bespoke verifier class.
 *
 * - Timestamped HMAC ({@see self::timestampedHmac}) — `{ts}.{body}` HMAC with a
 *   replay window. Stripe (`t`/`v1`, comma-separated) and Paddle (`ts`/`h1`,
 *   semicolon-separated) differ only in the element grammar.
 * - Raw-body HMAC ({@see self::hmacRawBody}) — HMAC of the raw body, hex or
 *   base64 encoded, with an optional prefix. Shopify (base64, no prefix),
 *   GitHub (hex, `sha256=` prefix).
 * - Token only ({@see self::tokenOnly}) — no body signature; the per-org URL
 *   token is the shared secret. Chargebee.
 *
 * @see \Siren\Inbound\Core\Interfaces\SignatureVerifier
 */
final class SignatureScheme
{
    public const KIND_TIMESTAMPED_HMAC = 'timestamped_hmac';
    public const KIND_HMAC = 'hmac';
    public const KIND_TOKEN_ONLY = 'token_only';

    public const ENCODING_HEX = 'hex';
    public const ENCODING_BASE64 = 'base64';

    /** Default replay tolerance for timestamped schemes, in seconds. */
    public const DEFAULT_TOLERANCE = 300;

    private string $kind;
    private ?string $header;
    private string $algo;
    private string $encoding;
    private string $prefix;
    private string $timestampKey;
    private string $signatureKey;
    private string $elementSeparator;
    private int $tolerance;

    /**
     * @param string $kind One of the KIND_* constants.
     * @param string|null $header Signature/topic header name, or null when unused.
     * @param string $algo Hash algorithm (e.g. 'sha256').
     * @param string $encoding Signature encoding for raw-body HMAC (hex|base64).
     * @param string $prefix Optional signature prefix (e.g. 'sha256=').
     * @param string $timestampKey Timestamped-HMAC timestamp element key (e.g. 't').
     * @param string $signatureKey Timestamped-HMAC signature element key (e.g. 'v1').
     * @param string $elementSeparator Separator between header elements (',' or ';').
     * @param int $tolerance Replay window in seconds for timestamped schemes.
     */
    private function __construct(
        string  $kind,
        ?string $header,
        string  $algo,
        string  $encoding,
        string  $prefix,
        string  $timestampKey,
        string  $signatureKey,
        string  $elementSeparator,
        int     $tolerance
    ) {
        $this->kind = $kind;
        $this->header = $header;
        $this->algo = $algo;
        $this->encoding = $encoding;
        $this->prefix = $prefix;
        $this->timestampKey = $timestampKey;
        $this->signatureKey = $signatureKey;
        $this->elementSeparator = $elementSeparator;
        $this->tolerance = $tolerance;
    }

    /**
     * Builds a timestamped-HMAC scheme ({ts}.{body} HMAC with a replay window).
     *
     * @param string $header The signature header name (e.g. 'Stripe-Signature').
     * @param string $algo Hash algorithm.
     * @param string $timestampKey The timestamp element key (Stripe 't', Paddle 'ts').
     * @param string $signatureKey The signature element key (Stripe 'v1', Paddle 'h1').
     * @param string $elementSeparator The element separator (Stripe ',', Paddle ';').
     * @param int $tolerance Replay tolerance in seconds.
     * @return self
     */
    public static function timestampedHmac(
        string $header,
        string $algo = 'sha256',
        string $timestampKey = 't',
        string $signatureKey = 'v1',
        string $elementSeparator = ',',
        int    $tolerance = self::DEFAULT_TOLERANCE
    ): self {
        return new self(
            self::KIND_TIMESTAMPED_HMAC,
            $header,
            $algo,
            self::ENCODING_HEX,
            '',
            $timestampKey,
            $signatureKey,
            $elementSeparator,
            $tolerance
        );
    }

    /**
     * Builds a raw-body HMAC scheme (HMAC of the raw body, hex or base64).
     *
     * @param string $header The signature header name (e.g. 'X-Shopify-Hmac-Sha256').
     * @param string $algo Hash algorithm.
     * @param string $encoding Signature encoding (hex|base64).
     * @param string $prefix Optional signature prefix (e.g. 'sha256=' for GitHub).
     * @return self
     */
    public static function hmacRawBody(
        string $header,
        string $algo = 'sha256',
        string $encoding = self::ENCODING_HEX,
        string $prefix = ''
    ): self {
        return new self(
            self::KIND_HMAC,
            $header,
            $algo,
            $encoding,
            $prefix,
            't',
            'v1',
            ',',
            self::DEFAULT_TOLERANCE
        );
    }

    /**
     * Builds a token-only scheme (no body signature; the URL token is the secret).
     *
     * @return self
     */
    public static function tokenOnly(): self
    {
        return new self(
            self::KIND_TOKEN_ONLY,
            null,
            'sha256',
            self::ENCODING_HEX,
            '',
            't',
            'v1',
            ',',
            self::DEFAULT_TOLERANCE
        );
    }

    /**
     * @return string One of the KIND_* constants.
     */
    public function getKind(): string
    {
        return $this->kind;
    }

    /**
     * @return string|null The signature/topic header name, or null when unused.
     */
    public function getHeader(): ?string
    {
        return $this->header;
    }

    /**
     * @return string The hash algorithm.
     */
    public function getAlgo(): string
    {
        return $this->algo;
    }

    /**
     * @return string The signature encoding (hex|base64).
     */
    public function getEncoding(): string
    {
        return $this->encoding;
    }

    /**
     * @return string The optional signature prefix.
     */
    public function getPrefix(): string
    {
        return $this->prefix;
    }

    /**
     * @return string The timestamped-HMAC timestamp element key.
     */
    public function getTimestampKey(): string
    {
        return $this->timestampKey;
    }

    /**
     * @return string The timestamped-HMAC signature element key.
     */
    public function getSignatureKey(): string
    {
        return $this->signatureKey;
    }

    /**
     * @return string The separator between header elements.
     */
    public function getElementSeparator(): string
    {
        return $this->elementSeparator;
    }

    /**
     * @return int The replay window in seconds.
     */
    public function getTolerance(): int
    {
        return $this->tolerance;
    }
}
