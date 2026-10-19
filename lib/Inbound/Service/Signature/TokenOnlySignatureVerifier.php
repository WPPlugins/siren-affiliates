<?php

namespace Siren\Inbound\Service\Signature;

use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Inbound\Core\Interfaces\SignatureVerifier;
use Siren\Inbound\Core\Models\SignatureScheme;

/**
 * Verifier for sources with no body signature (Chargebee).
 *
 * These platforms authenticate deliveries solely by the unguessable per-org URL
 * token, which the inbound framework already resolves and validates before the
 * source runs (see {@see \Siren\Inbound\Service\Rest\ReceiveInboundWebhook} and
 * the token auth middleware). By the time a source is asked to verify, the
 * token is proven and non-empty, so there is nothing further to check.
 *
 * @see \Siren\Inbound\Core\Models\SignatureScheme::tokenOnly()
 */
class TokenOnlySignatureVerifier implements SignatureVerifier
{
    /** @inheritDoc */
    public function verify(Request $request, string $secret, SignatureScheme $scheme): bool
    {
        // The URL token is the shared secret and was already validated upstream.
        return true;
    }
}
