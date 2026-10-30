<?php

namespace Siren\EventForwarding\Core\Interfaces;

/**
 * Turns the tracking token a connected site forwards into one of the
 * receiving side's opportunities.
 *
 * A connected site keeps the tracking value Siren Cloud gave the shopper's
 * referral visit and forwards it untouched, as `trackingToken`, in sales,
 * leads and coupon uses. The site cannot verify the value, so it never turns
 * it into an opportunity id itself. The receiving side decides here, with the
 * checks described on the bound resolver.
 *
 * A token is a signed opportunity id, such as `318.4f2a9c0b7e1d5a3f6c8b2e90`,
 * or a bare one, such as `318`, from a connector that stored the id before
 * Cloud signed it.
 */
interface TrackingTokenResolver
{
    /**
     * The opportunity the token names, or null when it names none this side
     * will accept.
     *
     * @param int|null $propertyId The Property the token came from, or null
     *        for an organization-wide sender. A resolver may use it to follow
     *        what that Property's own writes did to the opportunity, such as
     *        a merge.
     */
    public function resolveOpportunityId(string $token, ?int $propertyId = null): ?int;
}
