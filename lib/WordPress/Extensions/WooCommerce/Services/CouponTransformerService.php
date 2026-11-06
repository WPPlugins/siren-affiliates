<?php

namespace Siren\WordPress\Extensions\WooCommerce\Services;

use Siren\Commerce\Events\CouponApplied;
use Siren\Engagements\Core\Services\CouponAliasType;
use Siren\Opportunities\Core\Interfaces\ShopperOpportunityLocator;
use Siren\Opportunities\Core\Models\Opportunity;
use Siren\Opportunities\Service\LocatorGroups\CurrentUserOpportunity;

class CouponTransformerService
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
     * Locates an opportunity using the current user locator strategies, or
     * opens a fresh one when the shopper has none, or only an expired one.
     *
     * @return Opportunity|null The opportunity, or null if a fresh one could not be written.
     * @see ShopperOpportunityLocator::resolve()
     */
    public function locateOpportunity(): ?Opportunity
    {
        return $this->opportunityLocator->resolve(...$this->currentUserLocators->build());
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

        return new CouponApplied(strtoupper($couponCode), $opportunity, CouponAliasType::WOOCOMMERCE);
    }
}