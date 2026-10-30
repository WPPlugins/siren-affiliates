<?php

namespace Siren\WordPress\Extensions\NorthCommerce\Transformers;

use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Commerce\Events\SaleTriggered;
use Siren\Conversions\Core\Datastores\Conversion\ConversionDatastore;
use Siren\Engagements\Core\Datastores\Engagement\EngagementDatastore;
use Siren\Opportunities\Core\Models\Opportunity;
use Siren\Opportunities\Core\Interfaces\ShopperOpportunityLocator;
use Siren\Opportunities\Service\LocatorGroups\VisitorOpportunity;
use Siren\Transactions\Core\Interfaces\OrderSaleHistory;
use Siren\WordPress\Extensions\NorthCommerce\Adapters\OrderToTransactionDetailsAdapter;
use Siren\WordPress\Extensions\NorthCommerce\Services\RenewalOrderLocator;

class SaleTriggeredTransformer
{
    protected ConversionDatastore $conversions;
    protected OrderToTransactionDetailsAdapter $detailsAdapter;
    protected EngagementDatastore $engagements;
    protected ShopperOpportunityLocator $opportunityLocator;
    protected VisitorOpportunity $visitorLocators;
    protected OrderSaleHistory $sales;
    protected LoggerStrategy $logger;
    protected RenewalOrderLocator $renewalOrders;

    public function __construct(
        ConversionDatastore $conversions,
        OrderToTransactionDetailsAdapter $detailsAdapter,
        EngagementDatastore $engagements,
        ShopperOpportunityLocator $opportunityLocator,
        VisitorOpportunity $visitorLocators,
        OrderSaleHistory $sales,
        LoggerStrategy $logger,
        RenewalOrderLocator $renewalOrders,
        protected ?\Siren\WordPress\Extensions\NorthCommerce\Services\NorthCommerceRecords $records = null
    ) {
        $this->renewalOrders   = $renewalOrders;
        $this->conversions     = $conversions;
        $this->detailsAdapter  = $detailsAdapter;
        $this->engagements     = $engagements;
        $this->opportunityLocator = $opportunityLocator;
        $this->visitorLocators = $visitorLocators;
        $this->sales           = $sales;
        $this->logger          = $logger;
    }

    /**
     * Locates an opportunity for the given user by delegating to the opportunity locator service.
     *
     * @param int|null $userId The WordPress user ID, or null for a guest.
     * @return Opportunity|null Returns the located opportunity, or null if no opportunity is found.
     * @see ShopperOpportunityLocator
     */
    public function locateOpportunity(?int $userId = null): ?Opportunity
    {
        return $this->opportunityLocator->locateUsing(...$this->visitorLocators->build($userId));
    }

    /**
     * Whether the order's sale was already recorded here or sent to Siren Cloud.
     */
    protected function orderHasTransaction(string $orderId): bool
    {
        return $this->sales->hasSale($orderId, 'nc_order');
    }

    /**
     * Transforms NorthCommerce database row data into a SaleTriggered event.
     *
     * Validates that the order has an associated opportunity and has not already been processed. If valid, creates a new SaleTriggered event with the order details.
     *
     * @param mixed $event The event identifier.
     * @param string $table The database table name.
     * @param array $old The old row data.
     * @param array $new The new row data.
     * @param array $processed The processed row data containing order and customer information.
     * @return SaleTriggered|null Returns a SaleTriggered event if the order is valid and hasn't been processed, or null otherwise.
     * @see SaleTriggered
     */
    public function getSaleTriggeredEvent($event, $table, $old, $new, $processed): ?SaleTriggered
    {
        $orderId = Arr::get($processed, 'id');

        // A subscription's renewal order raises RenewalTriggered, see
        // RenewalTriggeredTransformer, never a sale of its own.
        if (is_string($orderId) && $orderId !== '' && $this->renewalOrders->isRenewal($orderId)) {
            return null;
        }

        $customer = Arr::get($processed, 'customer');
        $wpUserId = is_array($customer) ? Arr::get($customer, 'wp_user_id') : null;
        $hasValidWpUserId = (is_int($wpUserId) && $wpUserId > 0)
            || (is_string($wpUserId) && ctype_digit($wpUserId) && (int) $wpUserId > 0);

        if (!is_array($customer)) {
            $this->logger->warning('North Commerce order is missing expanded customer data.', [
                'order_id' => $orderId,
                'customer_id' => Arr::get($processed, 'customer_id'),
            ]);
        }

        if (null !== $wpUserId && !$hasValidWpUserId) {
            $this->logger->warning('North Commerce supplied an invalid WordPress user ID.', [
                'order_id' => $orderId,
                'customer_id' => Arr::get($processed, 'customer_id'),
                'wp_user_id' => $wpUserId,
            ]);
            $wpUserId = null;
        }

        $opportunity = $this->locateOpportunity(
            $hasValidWpUserId ? (int) $wpUserId : null
        );

        if ( ! $opportunity) {
            return null;
        }

        // Don't trigger a sale if the order has already been bound. This means this already happened.
        if ($this->orderHasTransaction($orderId)) {
            return null;
        }

        return new SaleTriggered(
            $opportunity->getId(),
            $this->detailsAdapter->toArray($orderId),
            'nc',
            $orderId,
            'nc_order',
            // The order's coupons, so Siren links the sale to their uses.
            array_values($this->records?->couponCodesOf((string) $orderId) ?? [])
        );
    }
}
