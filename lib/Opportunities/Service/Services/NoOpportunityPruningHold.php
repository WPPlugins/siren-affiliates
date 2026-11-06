<?php

namespace Siren\Opportunities\Service\Services;

use Siren\Opportunities\Core\Interfaces\OpportunityPruningHold;

/**
 * Lets pruning run. A site that runs its own engine queues no events and
 * receives no migration, so nothing it waits on can still bind an opportunity.
 */
class NoOpportunityPruningHold implements OpportunityPruningHold
{
    public function reason(): ?string
    {
        return null;
    }
}
