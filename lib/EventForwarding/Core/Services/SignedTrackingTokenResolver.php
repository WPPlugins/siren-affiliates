<?php

namespace Siren\EventForwarding\Core\Services;

use Siren\EventForwarding\Core\Interfaces\TrackingTokenResolver;
use Siren\Opportunities\Core\Services\OpportunityTrackingTokenService;

/**
 * Resolves a forwarded tracking token by its signature.
 *
 * - A signed token, `318.4f2a9c0b7e1d5a3f6c8b2e90`, resolves only when this
 *   organization signed it, with the current secret or a previous one. A
 *   forged or tampered tag, or one signed for another organization, names
 *   nothing.
 * - A bare whole number, `318`, still resolves. Every connector released so
 *   far stores the bare id Cloud answered a referral landing with, and a
 *   shopper referred before their store moved to Cloud carries the bare id
 *   their opportunity was given in the move. Refusing it would drop those
 *   sales, leads and coupon uses without a word. A connector that keeps
 *   signed tokens stops forwarding a bare cookie once its older cookies have
 *   expired (see {@see \Siren\WordPress\Connect\Forwarding\TrackingCookie}).
 * - Anything else names nothing.
 *
 * The opportunity is then read inside the organization the event came to,
 * so neither form reaches another organization's opportunities.
 *
 * @see OpportunityTrackingTokenService
 */
class SignedTrackingTokenResolver implements TrackingTokenResolver
{
    public function __construct(protected OpportunityTrackingTokenService $tokens)
    {
    }

    public function resolveOpportunityId(string $token, ?int $propertyId = null): ?int
    {
        return $this->tokens->resolveTrackingId($token);
    }
}
