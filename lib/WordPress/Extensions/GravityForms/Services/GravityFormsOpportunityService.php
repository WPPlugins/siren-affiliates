<?php

namespace Siren\WordPress\Extensions\GravityForms\Services;

use Siren\Opportunities\Core\Interfaces\ShopperOpportunityLocator;
use Siren\Opportunities\Core\Models\Opportunity;
use Siren\Opportunities\Service\LocatorGroups\VisitorOpportunity;

class GravityFormsOpportunityService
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
     * Locate opportunity for a Gravity Forms entry.
     *
     * @param array $entry The Gravity Forms entry.
     *
     * @return Opportunity|null
     */
    public function locateOpportunity(array $entry): ?Opportunity
    {
        // Try to locate opportunity from user ID if available
        $userId = $entry['created_by'] ?? null;
        return $this->opportunityLocator->locateUsing(...$this->visitorLocators->build($userId));
    }
}
