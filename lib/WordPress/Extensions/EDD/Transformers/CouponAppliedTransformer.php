<?php

namespace Siren\WordPress\Extensions\EDD\Transformers;

use Siren\Commerce\Events\CouponApplied;
use Siren\Engagements\Core\Services\CouponAliasType;
use Siren\Opportunities\Core\Interfaces\ShopperOpportunityLocator;
use Siren\Opportunities\Core\Models\Opportunity;
use Siren\Opportunities\Service\LocatorGroups\CurrentUserOpportunity;

class CouponAppliedTransformer
{
    protected ShopperOpportunityLocator $opportunityLocator;
    protected CurrentUserOpportunity $currentUserLocators;

    public function __construct(
        ShopperOpportunityLocator $locatorService,
        CurrentUserOpportunity $currentUserLocators
    ) {
        $this->opportunityLocator = $locatorService;
        $this->currentUserLocators = $currentUserLocators;
    }

    /**
     * Locate Opportunity.
     *
     * @return Opportunity|null
     */
    public function locateOpportunity() : ?Opportunity
    {
        return $this->opportunityLocator->locateUsing(...$this->currentUserLocators->build());
    }

    /**
     * Initialise `CouponApplied` event on locating valid opportunity.
     *
     * @param string $couponCode
     * @param mixed  $discounts
     *
     * @return CouponApplied|null
     */
    public function getCouponAppliedEvent(string $couponCode, mixed $discounts) : ?CouponApplied
    {
        $opportunity = $this->locateOpportunity();

        if (! $opportunity) {
            return null;
        }

        return new CouponApplied(strtoupper($couponCode), $opportunity, CouponAliasType::EDD);
    }
}