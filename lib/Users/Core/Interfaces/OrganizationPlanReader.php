<?php

namespace Siren\Users\Core\Interfaces;

use Siren\Users\Core\Exceptions\PlanUnreadableException;

/**
 * The plan the org in context is on, whoever is signed in.
 *
 * It answers about the org, not the session. A collaborator's session carries
 * an empty plan on purpose, so their gated writes stay closed, and a check
 * that reads that session would find every paid feature left out of an org
 * that has them. A question about what the org itself can do, such as which
 * payout methods it pays through, reads this instead.
 *
 * Wherever a platform binds no plan of its own for the org, the answer is the
 * one {@see EntitlementTokenProvider} gives.
 */
interface OrganizationPlanReader
{
    /**
     * @return string[]|null The org's capability tokens, or null for unrestricted.
     * @throws PlanUnreadableException When the plan could not be read.
     */
    public function currentPlan(): ?array;
}
