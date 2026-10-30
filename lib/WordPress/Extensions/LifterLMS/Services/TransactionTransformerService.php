<?php

namespace Siren\WordPress\Extensions\LifterLMS\Services;

use LLMS_Order;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Commerce\Events\CouponApplied;
use Siren\Engagements\Core\Services\CouponAliasType;
use Siren\Commerce\Events\RenewalTriggered;
use Siren\Commerce\Events\SaleTriggered;
use Siren\Opportunities\Core\Datastores\Opportunity\Interfaces\OpportunityDatastore;
use Siren\Opportunities\Core\Interfaces\ShopperOpportunityLocator;
use Siren\Opportunities\Core\Locators\OpportunityFromCookie;
use Siren\Opportunities\Core\Locators\OpportunityFromMappingTable;
use Siren\Opportunities\Core\Models\Opportunity;
use Siren\Transactions\Core\Interfaces\OrderSaleHistory;
use Siren\WordPress\Extensions\LifterLMS\Factories\LifterProductToTransactionDetailFactory;

class TransactionTransformerService
{
    protected OpportunityDatastore $opportunityDatastore;
    protected ShopperOpportunityLocator $opportunityLocator;
    protected LifterProductToTransactionDetailFactory $transactionDetailAdapter;
    protected LoggerStrategy $logger;
    protected OrderSaleHistory $sales;
    protected EventStrategy $event;

    public function __construct(
        OpportunityDatastore                    $datastore,
        ShopperOpportunityLocator               $opportunityLocator,
        LifterProductToTransactionDetailFactory $transactionDetailAdapter,
        OrderSaleHistory                        $sales,
        EventStrategy                                   $event,
        LoggerStrategy                          $logger
    )
    {
        $this->event = $event;
        $this->sales = $sales;
        $this->logger = $logger;
        $this->opportunityDatastore = $datastore;
        $this->opportunityLocator = $opportunityLocator;
        $this->transactionDetailAdapter = $transactionDetailAdapter;
    }

    public function locateOpportunity($orderId): ?Opportunity
    {
        $locators = [];

        if (!is_admin()) {
            $locators = [OpportunityFromCookie::getId()];
        }

        $userId = (new LLMS_Order($orderId))->user_id;

        if ($userId > 0) {
            $locators[] = [
                'locator' => OpportunityFromMappingTable::getId(),
                'transformer' => fn(OpportunityFromMappingTable $instance) => $instance->setExternalId($userId)->setExternalType('user')
            ];
        }

        return $this->opportunityLocator->locateUsing(...$locators);
    }


    /**
     * Whether the order's sale was already recorded here or sent to Siren Cloud.
     */
    protected function orderHasTransaction(int $orderId): bool
    {
        return $this->sales->hasSale($orderId, 'llms_order');
    }

    protected function maybeFireCouponAppliedEvent($order, Opportunity $opportunity): void
    {
        if (isset($order->coupon_code)) {
            $this->event->broadcast(new CouponApplied($order->coupon_code, $opportunity, CouponAliasType::LIFTERLMS));
        }
    }

    public function getSaleTriggeredEvent($order): ?SaleTriggered
    {
        if(!$order instanceof LLMS_Order){
            return null;
        }

        $opportunity = $this->locateOpportunity($order->id);

        if (!$opportunity) {
            return null;
        }

        // Don't trigger a sale if the order has already been bound. This means this already happened.
        if ($this->orderHasTransaction($order->id)) {
            return null;
        }

        // Lifter doesn't have a way to natively detect when a coupon is applied at checkout, so we have to do it here.
        $this->maybeFireCouponAppliedEvent($order, $opportunity);

        return new SaleTriggered(
            $opportunity->getId(),
            $this->transactionDetailAdapter->toArray($order->id),
            'llms',
            (string) $order->id,
            'llms_order',
            // The order's coupon, so Siren links the sale to its use.
            isset($order->coupon_code) ? [(string) $order->coupon_code] : []
        );
    }
}