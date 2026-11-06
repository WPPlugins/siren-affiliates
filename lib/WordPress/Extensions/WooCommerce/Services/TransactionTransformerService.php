<?php

namespace Siren\WordPress\Extensions\WooCommerce\Services;

use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Commerce\Adapters\FloatToIntPriceAdapter;
use Siren\Commerce\Events\SaleTriggered;
use Siren\Conversions\Core\Datastores\Conversion\Interfaces\ConversionDatastore;
use Siren\Engagements\Core\Datastores\Engagement\Interfaces\EngagementDatastore;
use Siren\Opportunities\Core\Interfaces\ShopperOpportunityLocator;
use Siren\Opportunities\Core\Models\Opportunity;
use Siren\Opportunities\Service\LocatorGroups\VisitorOpportunity;
use Siren\Transactions\Core\Interfaces\OrderSaleHistory;
use Siren\WordPress\Extensions\WooCommerce\Adapters\OrderToTransactionDetailsAdapter;
use WC_Order;

class TransactionTransformerService
{
    protected ShopperOpportunityLocator $opportunityLocator;
    protected VisitorOpportunity $visitorLocators;
    protected OrderSaleHistory $sales;
    protected LoggerStrategy $logger;
    protected EngagementDatastore $engagements;
    protected ConversionDatastore $conversions;
    protected OrderToTransactionDetailsAdapter $detailsAdapter;

    public function __construct(
        ConversionDatastore              $conversions,
        OrderToTransactionDetailsAdapter $adapter,
        EngagementDatastore              $engagements,
        ShopperOpportunityLocator        $opportunityLocator,
        VisitorOpportunity $visitorLocators,
        OrderSaleHistory                 $sales,
        LoggerStrategy                   $loggerStrategy
    )
    {
        $this->detailsAdapter = $adapter;
        $this->engagements = $engagements;
        $this->conversions = $conversions;
        $this->logger = $loggerStrategy;
        $this->sales = $sales;
        $this->opportunityLocator = $opportunityLocator;
        $this->visitorLocators = $visitorLocators;
    }

    /**
     * Locates the opportunity associated with a WooCommerce order.
     *
     * Retrieves the user ID from the order and uses visitor opportunity locators to identify
     * the corresponding opportunity. A shopper with none, or only an expired one, gets a
     * fresh opportunity.
     *
     * @param int $orderId The WooCommerce order ID.
     * @return Opportunity|null Returns the opportunity, or null if a fresh one could not be written.
     */
    public function locateOpportunity($orderId): ?Opportunity
    {
        $userId = (new \WC_Order($orderId))->get_user_id();
        return $this->opportunityLocator->resolve(...$this->visitorLocators->build($userId));
    }

    /**
     * Whether the order renews a WooCommerce Subscriptions subscription.
     */
    protected function isRenewalOrder(int $orderId): bool
    {
        return function_exists('wcs_order_contains_renewal') && wcs_order_contains_renewal($orderId);
    }

    /**
     * Whether the order's sale was already recorded here or sent to Siren
     * Cloud. WooCommerce raises the sale on a new order, on processing and
     * on completed, and only the first that gets through counts.
     */
    protected function orderHasTransaction(int $orderId): bool
    {
        return $this->sales->hasSale($orderId, 'wc_order');
    }

    /**
     * Creates a SaleTriggered event for a WooCommerce order if applicable.
     *
     * Locates the opportunity associated with the order and generates a sale event if the order
     * has not already been bound to a transaction, preventing duplicate processing.
     *
     * @param int|\WC_Order $orderId The WooCommerce order ID or order object.
     * @return SaleTriggered|null Returns the sale event if conditions are met, or null if the order is invalid, has no opportunity, or was already processed.
     */
    public function getSaleTriggeredEvent($orderId): ?SaleTriggered
    {
        // Find out if the order is an order object or an order ID.
        $orderId = WC()->order_factory->get_order_id($orderId);

        if (!$orderId) {
            return null;
        }

        // A WooCommerce Subscriptions renewal order raises RenewalTriggered,
        // see RenewalTransformerService, never a sale of its own.
        if ($this->isRenewalOrder($orderId)) {
            return null;
        }

        // Don't trigger a sale if the order has already been bound. This means this already happened.
        if ($this->orderHasTransaction($orderId)) {
            return null;
        }

        $transactionDetails = $this->detailsAdapter->toArray($orderId);

        // Don't trigger a sale if the order has no transaction details yet
        // This can happen when woocommerce_new_order fires before line items are persisted
        if (empty($transactionDetails)) {
            return null;
        }

        // Don't trigger a sale if the order contains only non-product details
        // (shipping, tax, fees, discounts) without any actual products.
        // This prevents committing incomplete transactions during woocommerce_new_order hook.
        $hasProductDetails = array_filter($transactionDetails, function ($detail) {
            return isset($detail['type']) && ($detail['type'] === 'product' || $detail['type'] === 'subscription');
        });

        if (empty($hasProductDetails)) {
            return null;
        }

        // Found last, so a fresh opportunity is only opened for a sale that is raised.
        $opportunity = $this->locateOpportunity($orderId);

        if (!$opportunity) {
            return null;
        }

        return new SaleTriggered($opportunity->getId(), $transactionDetails, 'wc', $orderId, 'wc_order', $this->couponCodesOf($orderId));
    }

    /**
     * The coupon codes the order used, so Siren links the sale to their uses.
     *
     * @param mixed $orderId
     * @return list<string>
     */
    protected function couponCodesOf($orderId): array
    {
        $order = function_exists('wc_get_order') ? wc_get_order($orderId) : null;

        return $order instanceof \WC_Order ? array_values(array_map('strval', $order->get_coupon_codes())) : [];
    }
}