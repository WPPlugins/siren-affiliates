<?php

namespace Siren\WordPress\Extensions\WooCommerce\Services;

use Siren\Vendor\PHPNomad\Auth\Interfaces\CurrentUserResolverStrategy;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Commerce\Adapters\FloatToIntPriceAdapter;
use Siren\Commerce\Events\SaleTriggered;
use Siren\Commerce\Models\CustomerFact;
use Siren\Conversions\Core\Datastores\Conversion\Interfaces\ConversionDatastore;
use Siren\Customers\Core\Interfaces\SaleBuyerHold;
use Siren\Customers\Service\Services\NoSaleBuyerHold;
use Siren\Engagements\Core\Datastores\Engagement\Interfaces\EngagementDatastore;
use Siren\Opportunities\Core\Interfaces\ShopperOpportunityLocator;
use Siren\Opportunities\Core\Locators\OpportunityFromCookie;
use Siren\Opportunities\Core\Locators\OpportunityFromHeader;
use Siren\Opportunities\Core\Models\Opportunity;
use Siren\Opportunities\Service\LocatorGroups\VisitorOpportunity;
use Siren\Transactions\Core\Interfaces\OrderSaleHistory;
use Siren\WordPress\Extensions\WooCommerce\Adapters\OrderToTransactionDetailsAdapter;
use Siren\WordPress\Integration\Requests\ShopperRequest;
use Throwable;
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
    protected CustomerTransformerService $customers;
    protected ShopperRequest $shopperRequest;
    protected CurrentUserResolverStrategy $users;
    protected SaleBuyerHold $buyerHold;

    public function __construct(
        ConversionDatastore              $conversions,
        OrderToTransactionDetailsAdapter $adapter,
        EngagementDatastore              $engagements,
        ShopperOpportunityLocator        $opportunityLocator,
        VisitorOpportunity $visitorLocators,
        OrderSaleHistory                 $sales,
        LoggerStrategy                   $loggerStrategy,
        CustomerTransformerService       $customers,
        ShopperRequest                   $shopperRequest,
        CurrentUserResolverStrategy      $users,
        SaleBuyerHold                    $buyerHold = new NoSaleBuyerHold()
    )
    {
        $this->buyerHold = $buyerHold;
        $this->customers = $customers;
        $this->shopperRequest = $shopperRequest;
        $this->users = $users;
        $this->detailsAdapter = $adapter;
        $this->engagements = $engagements;
        $this->conversions = $conversions;
        $this->logger = $loggerStrategy;
        $this->sales = $sales;
        $this->opportunityLocator = $opportunityLocator;
        $this->visitorLocators = $visitorLocators;
    }

    /**
     * Locates the opportunity a WooCommerce order's sale lands on.
     *
     * The browser's tracking header and cookie are read only when the person
     * at the keyboard is the buyer: the request is a shopper's own by
     * {@see ShopperRequest}, or the signed-in user is the order's account
     * holder, such as a store owner buying on their own store. Any other
     * request, such as staff confirming another person's payment, a gateway's
     * callback or an Action Scheduler run, carries someone else's browser or
     * none, so the sale finds the opportunity the order's account is mapped
     * to. A buyer with none, a guest, or one with only an expired opportunity
     * gets a fresh one.
     *
     * @param int $orderId The WooCommerce order ID.
     * @return Opportunity|null Returns the opportunity, or null if a fresh one could not be written.
     */
    public function locateOpportunity($orderId): ?Opportunity
    {
        $userId = (int) (new \WC_Order($orderId))->get_user_id();
        $locators = $this->visitorLocators->build($userId);

        if (!$this->isBuyersOwnRequest($userId)) {
            $browser = [OpportunityFromHeader::getId(), OpportunityFromCookie::getId()];
            $locators = array_values(array_filter($locators, static fn($locator): bool => !is_string($locator) || !in_array($locator, $browser, true)));
        }

        return $this->opportunityLocator->resolve(...$locators);
    }

    /**
     * Whether the browser this request carries is the buyer's: a shopper's
     * own request, or the order's account holder signed in. A guest's order
     * has account 0, which no signed-in user matches.
     */
    protected function isBuyersOwnRequest(int $orderAccount): bool
    {
        if ($this->shopperRequest->isShopperRequest()) {
            return true;
        }

        if ($orderAccount <= 0) {
            return false;
        }

        $user = $this->users->getCurrentUser();

        return $user !== null && (int) $user->getId() === $orderAccount;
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

        // Named before the sale is built, so a buyer who can't be named
        // leaves the sale raised with no customer rather than lost.
        $buyer = $this->buyerOf($orderId, $opportunity->getId());

        return new SaleTriggered($opportunity->getId(), $transactionDetails, 'wc', $orderId, 'wc_order', $this->couponCodesOf($orderId), $buyer);
    }

    /**
     * The customer the order names, as the checkout's customer step names
     * them, or null when it names no one, such as a guest with no billing
     * email. Read from the order alone, so the buyer is the order's in every
     * request, never whoever is signed in.
     *
     * Null without reading anything when {@see SaleBuyerHold} gives a
     * reason, as on a site connected to Siren Cloud, which names the buyer
     * of each sale the site forwards. Null as well when naming the buyer
     * throws, with a warning that names the integration, the order and the
     * error's class. The error's message is never logged, because it may
     * hold the email.
     */
    protected function buyerOf(int $orderId, int $opportunityId): ?CustomerFact
    {
        if ($this->buyerHold->reason() !== null) {
            return null;
        }

        $order = null;

        try {
            $order = new WC_Order($orderId);
            $fact = $this->customers->factFor($order, $opportunityId);
        } catch (Throwable $e) {
            $this->logger->warning('The buyer on a sale could not be named, so the sale carries no customer.', [
                'integration' => $order !== null && (int) $order->get_user_id() > 0 ? CustomerFact::WORDPRESS : CustomerTransformerService::INTEGRATION,
                'record' => 'wc_order ' . $orderId,
                'error' => get_class($e),
            ]);

            return null;
        }

        return $fact->namesSomeone() ? $fact : null;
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