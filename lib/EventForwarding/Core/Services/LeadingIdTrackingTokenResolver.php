<?php

namespace Siren\EventForwarding\Core\Services;

use Siren\EventForwarding\Core\Interfaces\TrackingTokenResolver;

/**
 * Reads the opportunity id at the front of a tracking token.
 *
 * This is the check sale ingestion applies to a `trackingId` today: the
 * value names an opportunity by its id, and ingestion then looks that
 * opportunity up. A token in the signed form, `318.4f2a9c0b7e1d5a3f6c8b2e90`,
 * is read the same way, by the id in front of the dot. Anything else names
 * no opportunity.
 *
 * Cloud binds {@see MergeFollowingTrackingTokenResolver}, which reads the
 * token here first. Signed tracking tokens (pull request #389) replace this
 * with a resolver that verifies the signature, in the same place.
 */
class LeadingIdTrackingTokenResolver implements TrackingTokenResolver
{
    /** A whole number id, optionally followed by a dot and a tag. */
    public const TOKEN_PATTERN = '/^([1-9][0-9]{0,17})(?:\.[A-Za-z0-9_-]{1,128})?$/';

    public function resolveOpportunityId(string $token, ?int $propertyId = null): ?int
    {
        if (preg_match(self::TOKEN_PATTERN, $token, $matches) !== 1) {
            return null;
        }

        return (int) $matches[1];
    }
}
