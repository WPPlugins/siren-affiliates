<?php

namespace Siren\Inbound\Service\Signature;

use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Inbound\Core\Interfaces\SignatureVerifier;
use Siren\Inbound\Core\Models\SignatureScheme;

/**
 * Fail-closed verifier returned for an unrecognized signature scheme kind.
 *
 * A misconfigured recipe must never wave traffic through, so an unknown scheme
 * resolves to this deny-all rather than a permissive default. In practice it is
 * unreachable — every shipped scheme uses a known kind — but it keeps the
 * factory total and the security posture safe by construction.
 *
 * @see \Siren\Inbound\Service\Signature\SignatureVerifierFactory::forScheme()
 */
class DenyAllSignatureVerifier implements SignatureVerifier
{
    /** @inheritDoc */
    public function verify(Request $request, string $secret, SignatureScheme $scheme): bool
    {
        return false;
    }
}
