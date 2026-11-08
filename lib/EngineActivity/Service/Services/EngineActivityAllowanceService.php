<?php

namespace Siren\EngineActivity\Service\Services;

/**
 * Resolves an org's monthly engine-activity allowance from its entitlements.
 *
 * The allowance is a fixed function of the plan tier (the published Cloud
 * pricing), so it resolves locally from the tier tokens already carried on
 * the session — no extra round-trip to the entitlement authority.
 *
 * The allowance is the plan's included monthly quantity — and it is an
 * enforcement input, not just display data. Past it, credits-mode orgs
 * draw prepaid credits per engagement, and pause-mode orgs (or orgs
 * whose credits run dry) stop accepting NEW engine work until the month
 * resets. Orgs are never auto-upgraded.
 *
 * @see \Siren\SaaS\EngineActivity\UsageThresholdAnnouncer Where the allowance meets billing.
 * @see \Siren\EngineActivity\Core\Interfaces\EngineGate Where pause standing is enforced.
 *
 * @see \Siren\Users\Service\Services\CapabilityService For the token vocabulary.
 * @see \Siren\EngineActivity\Service\Services\EngineActivityUsageService
 */
class EngineActivityAllowanceService
{
    /**
     * Monthly engine-activity allowance per plan tier, from the published
     * Cloud pricing. Tiers absent here (and Full-Service plans) are unlimited.
     *
     * @var array<string, int>
     */
    private const TIER_ALLOWANCES = [
        'essentials' => 5000,
        'plus' => 50000,
        'pro' => 100000,
    ];

    /**
     * The monthly limit of an org known to hold no plan, the same as Essentials.
     * Enough to see that Siren works, not so much that it costs a lot. Founder
     * ruling, 2026-11-06.
     */
    public const NO_PLAN_ALLOWANCE = 5000;

    /**
     * Resolves the monthly allowance the given entitlement tokens grant.
     *
     * Takes the highest allowance across all tier tokens present. Returns
     * null — unlimited — when the session is unrestricted (null tokens, no
     * authoritative authority) or when no recognised tier token is present:
     * without a known plan tier there is no ceiling to warn against, and an
     * absent warning is strictly better than a wrong one.
     *
     * An empty list stays null here on purpose. An outage answers with an
     * empty list as well as a lapse does, so the list cannot say the org holds
     * no plan. {@see \Siren\SaaS\EngineActivity\PlanStanding\PlanStandings}
     * reads the answer's status to apply {@see NO_PLAN_ALLOWANCE}.
     *
     * @param string[]|null $entitlements Raw entitlement tokens, or null for
     *                                    an unrestricted session.
     * @return int|null The monthly allowance, or null for unlimited.
     */
    public function allowanceFor(?array $entitlements): ?int
    {
        if ($entitlements === null) {
            return null;
        }

        $allowance = null;

        foreach ($entitlements as $token) {
            $tierAllowance = self::TIER_ALLOWANCES[$token] ?? null;

            if ($tierAllowance !== null && ($allowance === null || $tierAllowance > $allowance)) {
                $allowance = $tierAllowance;
            }
        }

        return $allowance;
    }

    /**
     * The tier with the highest allowance among the tokens, or null with none.
     *
     * @param string[] $entitlements
     */
    public function highestTier(array $entitlements): ?string
    {
        $highest = null;

        foreach ($entitlements as $token) {
            $allowance = self::TIER_ALLOWANCES[$token] ?? null;

            if ($allowance !== null && ($highest === null || $allowance > self::TIER_ALLOWANCES[$highest])) {
                $highest = $token;
            }
        }

        return $highest;
    }
}
