<?php

namespace Siren\WordPress\Extensions\GravityForms\Services;

use Siren\Opportunities\Core\Interfaces\OpportunityLocatorService;
use Siren\Opportunities\Core\Models\Opportunity;
use Siren\Opportunities\Service\LocatorGroups\VisitorOpportunity;

class GravityFormsOpportunityService
{
    protected OpportunityLocatorService $opportunityLocator;
    protected VisitorOpportunity $visitorLocators;

    public function __construct(
        OpportunityLocatorService $opportunityLocator,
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
