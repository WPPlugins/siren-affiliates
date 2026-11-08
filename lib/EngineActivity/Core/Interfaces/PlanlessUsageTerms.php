<?php

namespace Siren\EngineActivity\Core\Interfaces;

use Siren\EngineActivity\Core\Models\PlanlessTerms;

/**
 * The limit an org runs under when it is known to hold no plan.
 *
 * An empty entitlement list alone cannot say so, since an outage answers with
 * one too. Where nothing can tell, the default answers null and the org shows
 * no limit, as it always did.
 */
interface PlanlessUsageTerms
{
    /**
     * @param string $period The month, as 'Y-m'.
     * @param int $used The org's total for the month.
     */
    public function forCurrentOrg(string $period, int $used): ?PlanlessTerms;
}
