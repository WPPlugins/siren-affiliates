<?php

namespace Siren\WordPress\Extensions\NinjaForms\Services;

use Siren\Opportunities\Core\Interfaces\ShopperOpportunityLocator;
use Siren\Opportunities\Core\Models\Opportunity;
use Siren\Opportunities\Service\LocatorGroups\VisitorOpportunity;

class NinjaFormsOpportunityService
{
    protected ShopperOpportunityLocator $opportunityLocator;
    protected VisitorOpportunity $visitorLocators;

    public function __construct(
        ShopperOpportunityLocator $opportunityLocator,
        VisitorOpportunity $visitorLocators
    )
    {
        $this->opportunityLocator = $opportunityLocator;
        $this->visitorLocators = $visitorLocators;
    }

    /**
     * Locate opportunity for a Ninja Forms submission.
     *
     * @param int|null $userId The WordPress user ID of the submitter, or null if anonymous.
     *
     * @return Opportunity|null
     */
    public function locateOpportunity(?int $userId): ?Opportunity
    {
        return $this->opportunityLocator->locateUsing(...$this->visitorLocators->build($userId));
    }
}
