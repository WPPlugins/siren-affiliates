<?php

namespace Siren\WordPress\Extensions\NorthCommerce\Transformers;

use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Commerce\Events\CouponApplied;
use Siren\Engagements\Core\Services\CouponAliasType;
use Siren\Opportunities\Core\Models\Opportunity;
use Siren\Opportunities\Core\Interfaces\ShopperOpportunityLocator;
use Siren\Opportunities\Service\LocatorGroups\CurrentUserOpportunity;

class CouponAppliedTransformer
{
    protected ShopperOpportunityLocator $opportunityLocator;
    protected CurrentUserOpportunity $currentUserLocators;
    protected \North_Commerce_Db_Entity_Access $ea;

    public function __construct(
        ShopperOpportunityLocator $locatorService,
        CurrentUserOpportunity $currentUserLocators
    ) {
        $this->opportunityLocator = $locatorService;
        $this->currentUserLocators = $currentUserLocators;

        $agent = \North_Commerce_Db_Agent::instance();
        $this->ea = $agent->entityAccess();
    }

    /**
     * Locates an opportunity using the current user locator strategies.
     *
     * @return Opportunity|null The opportunity, fresh when the shopper had none, or null if one could not be written.
     * @see ShopperOpportunityLocator::resolve()
     */
    public function locateOpportunity() : ?Opportunity
    {
        return $this->opportunityLocator->resolve(...$this->currentUserLocators->build());
    }

    /**
     * Retrieves the coupon code associated with a NorthCommerce order.
     *
     * @param string $orderId The ID of the order to retrieve the coupon code for.
     * @return string The coupon code name, or empty string if no coupon is found.
     */
    public function getCouponCodeByOrderId(string $orderId) : string
    {
        // Get the `coupon_id` attached to order.
        $couponId = Arr::get($this->ea->get('coupon_orders', [
          'order_id' => $orderId,
        ]), 'coupon_id');

        // Find coupon name based on the coupon id.
        return Arr::get($this->ea->get('coupons', ['id' => $couponId]), 'name');
    }

    /**
     * Transforms a NorthCommerce database update event into a CouponApplied event when a coupon is used.
     *
     * @param mixed $event The database event data.
     * @param string $table The name of the database table being updated.
     * @param array $old The previous record state before the update.
     * @param array $new The new record state after the update.
     * @param array $processed The processed record data containing the order ID.
     * @return CouponApplied|null The CouponApplied event if an opportunity is located, null otherwise.
     */
    public function getCouponAppliedEvent($event, $table, $old, $new, $processed) : ?CouponApplied
    {
        $opportunity = $this->locateOpportunity();

        if (! $opportunity) {
            return null;
        }

        $orderId = Arr::get($processed, 'id');

        $couponCode = $this->getCouponCodeByOrderId($orderId);

        return new CouponApplied($couponCode, $opportunity, CouponAliasType::NORTH_COMMERCE);
    }
}