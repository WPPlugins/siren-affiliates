<?php

namespace Siren\Opportunities\Service\Services;

use Siren\Opportunities\Core\Interfaces\OpportunityLocatorService;
use Siren\Opportunities\Core\Interfaces\ShopperOpportunityLocator;
use Siren\Opportunities\Core\Models\Opportunity;

/**
 * Finds a shopper's opportunity in the store's own records, with the
 * locators the integration hands it.
 *
 * Every edition runs its own engine and keeps its own opportunities, so this
 * is the answer there. The Siren Cloud connector binds its own, since Siren
 * Cloud keeps the shopper's opportunity.
 */
class LocalShopperOpportunityLocator implements ShopperOpportunityLocator
{
    public function __construct(protected OpportunityLocatorService $opportunities)
    {
    }

    public function locateUsing(...$locators): ?Opportunity
    {
        return $this->opportunities->locateUsing(...$locators);
    }
}
