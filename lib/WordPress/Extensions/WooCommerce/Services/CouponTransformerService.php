<?php

namespace Siren\WordPress\Extensions\WooCommerce\Services;

use Siren\Commerce\Events\CouponApplied;
use Siren\Opportunities\Core\Interfaces\OpportunityLocatorService;
use Siren\Opportunities\Core\Models\Opportunity;
use Siren\Opportunities\Service\LocatorGroups\CurrentUserOpportunity;

class CouponTransformerService
{
    protected OpportunityLocatorService $opportunityLocator;
    protected CurrentUserOpportunity $currentUserLocators;

    public function __construct(
        OpportunityLocatorService $locatorService,
        CurrentUserOpportunity $currentUserLocators
    ) {
        $this->opportunityLocator = $locatorService;
        $this->currentUserLocators = $currentUserLocators;
    }

    /**
     * Locates an opportunity using the current user locator strategies.
     *
     * @return Opportunity|null The located opportunity if found, null otherwise.
     * @see OpportunityLocatorService::locateUsing()
     */
    public function locateOpportunity(): ?Opportunity
    {
        return $this->opportunityLocator->locateUsing(...$this->currentUserLocators->build());
    }

    /**
     * Retrieves the CouponUsed event.
     *
     * @param string $couponCode The code of the coupon that was used.
     *
     * @return CouponApplied|null The CouponUsed event object if the opportunity was found, null otherwise.
     */
    public function getCouponUsedEvent(string $couponCode): ?CouponApplied
    {
        $opportunity = $this->locateOpportunity();

        if (!$opportunity) {
            return null;
        }

        return new CouponApplied(strtoupper($couponCode), $opportunity);
    }
}