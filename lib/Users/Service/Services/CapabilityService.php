<?php

namespace Siren\Users\Service\Services;

/**
 * Resolves whether a session's entitlements grant a given capability.
 *
 * The entitlement authority (auth.sirenaffiliates.com) reports a list of
 * tokens per account. A token is either a granular capability slug (e.g.
 * `collaborator-groups`, {@see \Siren\Users\Core\Enums\Capabilities}) or a
 * coarse tier token (`essentials`/`plus`/`pro`). This service normalises both
 * shapes: it expands a tier token into the cumulative set of granular
 * capabilities that tier includes, and passes granular slugs through
 * unchanged. Gating code therefore only ever asks about a granular capability
 * and gets a correct answer whichever shape the authority reports.
 *
 * A null entitlement list means the session carries no capability truth (no
 * authoritative authority configured); such a session is unrestricted, so
 * every capability is granted. This preserves the pre-capability behaviour for
 * dev, tests, and any environment without the auth service.
 *
 * @see \Siren\Users\Core\Interfaces\HasCapabilities
 * @see \Siren\Users\Core\Enums\Capabilities
 */
class CapabilityService
{
    /**
     * Coarse tiers, lowest to highest. A tier token grants its own
     * capabilities plus every lower tier's (cumulative), matching the
     * WordPress "each tier extends the one below" ladder.
     *
     * @var string[]
     */
    private const TIER_ORDER = ['essentials', 'plus', 'pro'];

    /**
     * The granular capabilities each tier introduces (not cumulative here;
     * {@see expand()} accumulates down the ladder).
     *
     * @var array<string, string[]>
     */
    private const TIER_CAPABILITIES = [
        'essentials' => ['program-groups', 'distributors', 'custom-currencies', 'product-ownership'],
        'plus' => ['collaborator-groups', 'stripe-payouts', 'paypal-payouts', 'customer-suppression-filters', 'customer-linking', 'notification-rules', 'notification-timing', 'audience-conditions', 'enrollers'],
        'pro' => ['headless-event-ingestion', 'reporting-line-overrides', 'custom-events'],
    ];

    /**
     * The lowest tier that includes the named capability, or null when no tier
     * introduces it (an unknown or purely granular slug).
     *
     * Gating code uses this to name the plan a merchant needs, so the tier
     * ladder stays defined in exactly one place.
     */
    public function minimumTierFor(string $capability): ?string
    {
        foreach (self::TIER_ORDER as $tier) {
            if (in_array($capability, self::TIER_CAPABILITIES[$tier], true)) {
                return $tier;
            }
        }

        return null;
    }

    /**
     * The highest of the given tiers, or null when none is a known tier.
     *
     * Used to name a single plan when several capabilities are missing at once:
     * the top one covers the rest, so it is the only upgrade worth offering.
     *
     * @param array<int, string|null> $tiers
     */
    public function highestTier(array $tiers): ?string
    {
        $highest = null;
        $highestIndex = -1;

        foreach ($tiers as $tier) {
            $index = $tier === null ? false : array_search($tier, self::TIER_ORDER, true);
            if ($index !== false && $index > $highestIndex) {
                $highest = $tier;
                $highestIndex = $index;
            }
        }

        return $highest;
    }

    /**
     * Whether the given entitlement tokens grant the named capability.
     *
     * @param string[]|null $entitlements Raw tokens, or null for an
     *                                    unrestricted (non-authoritative) session.
     * @param string $capability A granular capability slug.
     */
    public function grants(?array $entitlements, string $capability): bool
    {
        if ($entitlements === null) {
            return true;
        }

        return in_array($capability, $this->expand($entitlements), true);
    }

    /**
     * Expand raw entitlement tokens into the full granular capability set they
     * grant. Granular slugs pass through; tier tokens expand cumulatively.
     *
     * @param string[] $entitlements
     * @return string[]
     */
    public function expand(array $entitlements): array
    {
        $capabilities = [];

        foreach ($entitlements as $token) {
            // A granular slug is itself a capability; keep it so granular
            // authority responses work without any mapping.
            $capabilities[] = $token;

            $tierIndex = array_search($token, self::TIER_ORDER, true);
            if ($tierIndex === false) {
                continue;
            }

            // Cumulative: this tier and every tier below it.
            foreach (array_slice(self::TIER_ORDER, 0, $tierIndex + 1) as $tier) {
                foreach (self::TIER_CAPABILITIES[$tier] as $capability) {
                    $capabilities[] = $capability;
                }
            }
        }

        return array_values(array_unique($capabilities));
    }
}
