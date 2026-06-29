<?php

namespace Siren\Opportunities\Service\LocatorGroups;

use Siren\Opportunities\Core\Locators\OpportunityFromCookie;
use Siren\Opportunities\Core\Locators\OpportunityFromHeader;
use Siren\Opportunities\Core\Locators\OpportunityFromMappingTable;

/**
 * Standard visitor opportunity locator group.
 *
 * Used for resolving opportunities when we have a site visitor - tries header first,
 * then cookie, then falls back to user mapping if a userId is available.
 *
 * This is the most common pattern across transactions, form submissions, and general site visits.
 */
class VisitorOpportunity
{
    /**
     * Build locator set for a visitor, optionally with a known user ID.
     *
     * @param int|null $userId Optional user ID to include in the fallback chain
     * @return array Array of locator configurations compatible with OpportunityLocatorService::locateUsing()
     */
    public function build(?int $userId = null): array
    {
        $locators = [
            OpportunityFromHeader::getId(),
            OpportunityFromCookie::getId()
        ];

        if ($userId && $userId > 0) {
            $locators[] = [
                'locator' => OpportunityFromMappingTable::getId(),
                'transformer' => fn(OpportunityFromMappingTable $instance) => $instance
                    ->setExternalId($userId)
                    ->setExternalType('user')
            ];
        }

        return $locators;
    }
}
