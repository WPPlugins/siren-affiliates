<?php

namespace Siren\WordPress\Extensions\EDD\Transformers;

use Siren\Commerce\Events\SaleTriggered;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Conversions\Core\Datastores\Conversion\Interfaces\ConversionDatastore;
use Siren\Engagements\Core\Datastores\Engagement\Interfaces\EngagementDatastore;
use Siren\Opportunities\Core\Interfaces\ShopperOpportunityLocator;
use Siren\Opportunities\Service\LocatorGroups\VisitorOpportunity;
use Siren\Opportunities\Core\Models\Opportunity;
use Siren\Transactions\Core\Interfaces\OrderSaleHistory;
use Siren\WordPress\Extensions\EDD\Adapters\OrderToTransactionDetailsAdapter;

class SaleTriggeredTransformer
{
    /** The status Easy Digital Downloads Recurring gives a renewal payment. */
    public const RENEWAL_STATUS = 'edd_subscription';

    protected ShopperOpportunityLocator        $opportunityLocator;
    protected VisitorOpportunity $visitorLocators;
    protected OrderSaleHistory                 $sales;
    protected LoggerStrategy                   $logger;
    protected EngagementDatastore              $engagements;
    protected ConversionDatastore              $conversions;
    protected OrderToTransactionDetailsAdapter $detailsAdapter;

    public function __construct(
      ConversionDatastore $conversions,
      OrderToTransactionDetailsAdapter $adapter,
      EngagementDatastore $engagements,
      ShopperOpportunityLocator $opportunityLocator,
      VisitorOpportunity $visitorLocators,
      OrderSaleHistory $sales,
      LoggerStrategy $loggerStrategy
    ) {
        $this->detailsAdapter = $adapter;
        $this->engagements = $engagements;
        $this->conversions = $conversions;
        $this->logger = $loggerStrategy;
        $this->sales = $sales;
        $this->opportunityLocator = $opportunityLocator;
        $this->visitorLocators = $visitorLocators;
    }

    /**
     * Locate opportunity.
     *
     * @param $orderId
     *
     * @return Opportunity|null
     */
    public function locateOpportunity($orderId) : ?Opportunity
    {
        $order = edd_get_payment($orderId);
        $userId = ($order && $order->user_id) ? $order->user_id : null;

        return $this->opportunityLocator->locateUsing(...$this->visitorLocators->build($userId));
    }

    /**
     * Whether the payment is a renewal Easy Digital Downloads Recurring
     * recorded, which it does with the `edd_subscription` status.
     *
     * @param int $orderId
     * @param mixed $orderData What EDD handed the hook, when it is the payment's data.
     *
     * @return bool
     */
    protected function isRenewalPayment(int $orderId, mixed $orderData): bool
    {
        if (is_array($orderData) && ($orderData['status'] ?? null) === self::RENEWAL_STATUS) {
            return true;
        }

        $payment = function_exists('edd_get_payment') ? edd_get_payment($orderId) : null;

        return is_object($payment) && ($payment->status ?? null) === self::RENEWAL_STATUS;
    }

    /**
     * Whether the order's sale was already recorded here or sent to Siren Cloud.
     *
     * @param int $orderId
     *
     * @return bool
     */
    protected function orderHasTransaction(int $orderId): bool
    {
        return $this->sales->hasSale($orderId, 'edd_order');
    }

    /**
     * Initialize SaleTriggeredEvent for valid opportunity.
     *
     * @param $orderId
     * @param $orderData
     *
     * @return SaleTriggered|null
     */
    public function getSaleTriggeredEvent($orderId, $orderData) : ?SaleTriggered
    {
        if (! is_int($orderId)) {
            return null;
        }

        // An Easy Digital Downloads Recurring renewal payment raises
        // RenewalTriggered, see RenewalTriggeredTransformer, never a sale of
        // its own.
        if ($this->isRenewalPayment($orderId, $orderData)) {
            return null;
        }

        $opportunity = $this->locateOpportunity($orderId);

        if (! $opportunity) {
            return null;
        }

        // Don't trigger a sale if the order has already been bound. This means this already happened.
        if ($this->orderHasTransaction($orderId)) {
            return null;
        }

        return new SaleTriggered(
          $opportunity->getId(),
          $this->detailsAdapter->toArray($orderId),
          'edd',
          $orderId,
          'edd_order',
          $this->couponCodesOf($orderId)
        );
    }

    /**
     * The discount codes the order used, so Siren links the sale to their
     * uses. Easy Digital Downloads keeps each on the order as a discount
     * adjustment, described by its code.
     *
     * @return list<string>
     */
    protected function couponCodesOf(int $orderId): array
    {
        if (!function_exists('edd_get_order_adjustments')) {
            return [];
        }

        $codes = [];
        $adjustments = edd_get_order_adjustments(['object_id' => $orderId, 'object_type' => 'order', 'type' => 'discount']);

        foreach (is_array($adjustments) ? $adjustments : [] as $adjustment) {
            if (is_object($adjustment) && isset($adjustment->description)) {
                $codes[] = (string) $adjustment->description;
            }
        }

        return $codes;
    }

}