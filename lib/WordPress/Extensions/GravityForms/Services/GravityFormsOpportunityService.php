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
        return $this->opportunityLocator->resolve(...$this->visitorLocators->build($this->creatorId($entry)));
    }

    /**
     * The submitter's user ID. Gravity Forms stores it as a numeric string,
     * and leaves it empty or null for a guest, so anything other than a
     * positive whole number means no user.
     *
     * @param array<array-key, mixed> $entry The Gravity Forms entry.
     *
     * @return int|null
     */
    protected function creatorId(array $entry): ?int
    {
        $createdBy = $entry['created_by'] ?? null;

        if (is_int($createdBy)) {
            return $createdBy > 0 ? $createdBy : null;
        }

        if (is_string($createdBy) && ctype_digit($createdBy) && (int) $createdBy > 0) {
            return (int) $createdBy;
        }

        return null;
    }
}
