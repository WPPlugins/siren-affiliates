<?php

namespace Siren\Inbound\Service\Signature;

use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Inbound\Core\Interfaces\SignatureVerifier;
use Siren\Inbound\Core\Models\SignatureScheme;
use Siren\Inbound\Service\Stripe\StripeWebhookSignatureVerifier;

/**
 * Recipe-driven verifier for the timestamped-HMAC family (Stripe, Paddle).
 *
 * Reads the scheme's signature header and the raw body, then delegates the
 * `{ts}.{body}` HMAC + replay-window check to the native
 * {@see StripeWebhookSignatureVerifier}, passing the scheme's element grammar
 * (`t`/`v1`/`,` for Stripe, `ts`/`h1`/`;` for Paddle). The grammar is the only
 * per-source difference, so both drop in as {@see SignatureScheme} config.
 *
 * @see \Siren\Inbound\Core\Models\SignatureScheme::timestampedHmac()
 */
class TimestampedHmacSignatureVerifier implements SignatureVerifier
{
    protected StripeWebhookSignatureVerifier $verifier;

    public function __construct(StripeWebhookSignatureVerifier $verifier)
    {
        $this->verifier = $verifier;
    }

    /** @inheritDoc */
    public function verify(Request $request, string $secret, SignatureScheme $scheme): bool
    {
        $header = $request->getHeader((string) $scheme->getHeader());

        if (!is_string($header) || $header === '') {
            return false;
        }

        return $this->verifier->verify(
            $request->getBody(),
            $header,
            $secret,
            $scheme->getTolerance(),
            null,
            $scheme->getTimestampKey(),
            $scheme->getSignatureKey(),
            $scheme->getElementSeparator()
        );
    }
}
