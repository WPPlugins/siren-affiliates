<?php

namespace Siren\Opportunities\Core\Interfaces;

/**
 * Says why the current org's opportunities must not be pruned right now.
 *
 * Pruning reads an opportunity's bindings and engagements. Anything that may
 * still add them, such as a queued visit waiting to replay or a store's
 * migration still landing its rows, holds pruning off until it is done.
 */
interface OpportunityPruningHold
{
    /**
     * Why pruning waits, or null when it may run.
     */
    public function reason(): ?string;
}
