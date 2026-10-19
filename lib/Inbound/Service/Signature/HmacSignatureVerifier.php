<?php

namespace Siren\Inbound\Service\Signature;

use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Inbound\Core\Interfaces\SignatureVerifier;
use Siren\Inbound\Core\Models\SignatureScheme;

/**
 * Recipe-driven verifier for the raw-body HMAC family (Shopify, GitHub).
 *
 * Computes `hash_hmac(algo, rawBody, secret)` and compares it, constant-time,
 * against the value in the scheme's signature header. The digest encoding
 * (base64 for Shopify, hex for GitHub) and an optional prefix (`sha256=` for
 * GitHub) come from the {@see SignatureScheme}, so both are pure config.
 *
 * @see \Siren\Inbound\Core\Models\SignatureScheme::hmacRawBody()
 */
class HmacSignatureVerifier implements SignatureVerifier
{
    /** @inheritDoc */
    public function verify(Request $request, string $secret, SignatureScheme $scheme): bool
    {
        if ($secret === '') {
            return false;
        }

        $header = $request->getHeader((string) $scheme->getHeader());

        if (!is_string($header) || $header === '') {
            return false;
        }

        $digest = hash_hmac($scheme->getAlgo(), $request->getBody(), $secret, true);

        $encoded = $scheme->getEncoding() === SignatureScheme::ENCODING_BASE64
            ? base64_encode($digest)
            : bin2hex($digest);

        $expected = $scheme->getPrefix() . $encoded;

        return hash_equals($expected, $header);
    }
}
