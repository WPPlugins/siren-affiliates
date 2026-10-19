<?php

namespace Siren\Inbound\Core\Interfaces;

use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Inbound\Core\Models\SignatureScheme;

/**
 * Verifies that a webhook delivery was genuinely signed by its platform.
 *
 * A verifier reads the raw request (signature header + raw body), interprets
 * the {@see SignatureScheme}'s parameters, and returns whether the signature is
 * valid. Implementations must compare in constant time and reject stale
 * timestamps where the scheme includes one.
 *
 * One implementation exists per signature family — timestamped HMAC, raw-body
 * HMAC, token-only — and {@see \Siren\Inbound\Service\Signature\SignatureVerifierFactory}
 * selects the right one from the scheme's kind.
 *
 * @see \Siren\Inbound\Core\Models\SignatureScheme
 */
interface SignatureVerifier
{
    /**
     * Verifies the request's signature against the scheme.
     *
     * @param Request $request The raw HTTP request (signature header + raw body).
     * @param string $secret The per-org signing secret configured for this source.
     * @param SignatureScheme $scheme The scheme describing how to verify.
     * @return bool True when the signature is valid.
     */
    public function verify(Request $request, string $secret, SignatureScheme $scheme): bool;
}
