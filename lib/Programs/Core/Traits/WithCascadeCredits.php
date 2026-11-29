<?php

namespace Siren\Programs\Core\Traits;

use Siren\Engagements\Core\Interfaces\CreditsOtherCollaborators;
use Siren\Engagements\Core\Interfaces\EngagementCalculationStrategyProviderService;
use Siren\Users\Core\Interfaces\PlanGate;
use Siren\Users\Core\Interfaces\RequiresCapability;

/**
 * For a sale rule whose sentence says what happens to a member's uplines:
 * whether a program here can credit someone other than the collaborator
 * who engaged, as Pro's upline cascade does.
 *
 * A cascade makes an engagement for each upline, so the rules judge an
 * upline like anyone else on the sale.
 *
 * @property-read EngagementCalculationStrategyProviderService|null $calculations
 * @property-read PlanGate|null $plan
 */
trait WithCascadeCredits
{
    /**
     * Whether a calculation that credits other collaborators is bound and
     * the plan lets a program pick it.
     */
    protected function creditsOthers(): bool
    {
        if ($this->calculations === null) {
            return false;
        }

        foreach ($this->calculations->getAll() as $calculation) {
            if (!$calculation instanceof CreditsOtherCollaborators) {
                continue;
            }

            if ($calculation instanceof RequiresCapability && ($this->plan === null || !$this->plan->allows($calculation->getRequiredCapability()))) {
                continue;
            }

            return true;
        }

        return false;
    }
}
