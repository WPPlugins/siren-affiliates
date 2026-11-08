<?php

namespace Siren\EngineActivity\Service\Providers;

use Siren\EngineActivity\Core\Interfaces\PlanlessUsageTerms;
use Siren\EngineActivity\Core\Models\PlanlessTerms;

/**
 * The default: nothing here can tell that an org holds no plan.
 */
class NoPlanlessUsageTerms implements PlanlessUsageTerms
{
    public function forCurrentOrg(string $period, int $used): ?PlanlessTerms
    {
        return null;
    }
}
