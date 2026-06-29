<?php

namespace Siren\WordPress\Extensions\NinjaForms\Services;

use Siren\Opportunities\Core\Interfaces\OpportunityLocatorService;
use Siren\Opportunities\Core\Models\Opportunity;
use Siren\Opportunities\Service\LocatorGroups\VisitorOpportunity;

class NinjaFormsOpportunityService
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
