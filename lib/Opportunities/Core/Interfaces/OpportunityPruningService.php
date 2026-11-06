<?php

namespace Siren\Opportunities\Core\Interfaces;

use DateTimeInterface;

interface OpportunityPruningService
{
    /**
     * Whether the opportunity may be removed now: it has no identifying
     * binding, no engagement that must be kept, and no activity in the last
     * 24 hours.
     */
    public function isPrunable(int $opportunityId, DateTimeInterface $now): bool;

    /**
     * The ids among $opportunityIds that {@see isPrunable()} allows, read
     * for the whole list at once. An id with no opportunity is not prunable.
     *
     * @param int[] $opportunityIds
     * @return int[]
     */
    public function prunableAmong(array $opportunityIds, DateTimeInterface $now): array;

    /**
     * Removes an opportunity when {@see isPrunable()} says it may be.
     */
    public function prune(int $opportunityId, DateTimeInterface $now): bool;
}
