<?php

namespace Siren\Inbound\Service\Signature;

use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Inbound\Core\Interfaces\SignatureVerifier;
use Siren\Inbound\Core\Models\SignatureScheme;

/**
 * Selects the concrete {@see SignatureVerifier} for a {@see SignatureScheme}.
 *
 * One verifier exists per signature family; this factory maps a scheme's kind to
 * the right one so {@see \Siren\Inbound\Service\Sources\GenericCommerceSource}
 * never has to know which family a recipe uses. An unrecognized kind resolves to
 * the token-only verifier's opposite — a deny-all — so a misconfigured scheme
 * fails closed rather than waving traffic through.
 */
class SignatureVerifierFactory
{
    protected TimestampedHmacSignatureVerifier $timestampedHmac;
    protected HmacSignatureVerifier $hmac;
    protected TokenOnlySignatureVerifier $tokenOnly;
    protected LoggerStrategy $logger;

    public function __construct(
        TimestampedHmacSignatureVerifier $timestampedHmac,
        HmacSignatureVerifier            $hmac,
        TokenOnlySignatureVerifier       $tokenOnly,
        LoggerStrategy                   $logger
    ) {
        $this->timestampedHmac = $timestampedHmac;
        $this->hmac = $hmac;
        $this->tokenOnly = $tokenOnly;
        $this->logger = $logger;
    }

    /**
     * Resolves the verifier for a scheme.
     *
     * @param SignatureScheme $scheme The scheme to resolve.
     * @return SignatureVerifier
     */
    public function forScheme(SignatureScheme $scheme): SignatureVerifier
    {
        switch ($scheme->getKind()) {
            case SignatureScheme::KIND_TIMESTAMPED_HMAC:
                return $this->timestampedHmac;
            case SignatureScheme::KIND_HMAC:
                return $this->hmac;
            case SignatureScheme::KIND_TOKEN_ONLY:
                return $this->tokenOnly;
            default:
                $this->logger->warning('Unknown inbound signature scheme kind: ' . $scheme->getKind());

                return new DenyAllSignatureVerifier();
        }
    }
}
