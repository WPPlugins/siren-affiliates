<?php

namespace Siren\WordPress\Extensions\WooCommerce\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Commerce\Adapters\FloatToIntPriceAdapter;
use Siren\Commerce\Events\SaleTriggered;
use Siren\Conversions\Core\Datastores\Conversion\Interfaces\ConversionDatastore;
use Siren\Engagements\Core\Datastores\Engagement\Interfaces\EngagementDatastore;
use Siren\Mappings\Core\Datastores\Mapping\Interfaces\MappingDatastore;
use Siren\Opportunities\Core\Interfaces\OpportunityLocatorService;
use Siren\Opportunities\Core\Models\Opportunity;
use Siren\Opportunities\Service\LocatorGroups\VisitorOpportunity;
use Siren\WordPress\Extensions\WooCommerce\Adapters\OrderToTransactionDetailsAdapter;
use WC_Order;

class TransactionTransformerService
{
    protected OpportunityLocatorService $opportunityLocator;
    protected VisitorOpportunity $visitorLocators;
    protected MappingDatastore $mappings;
    protected LoggerStrategy $logger;
    protected EngagementDatastore $engagements;
    protected ConversionDatastore $conversions;
    protected OrderToTransactionDetailsAdapter $detailsAdapter;

    public function __construct(
        ConversionDatastore              $conversions,
        OrderToTransactionDetailsAdapter $adapter,
        EngagementDatastore              $engagements,
        OpportunityLocatorService        $opportunityLocator,
        VisitorOpportunity $visitorLocators,
        MappingDatastore                 $mappings,
        LoggerStrategy                   $loggerStrategy
    )
    {
        $this->detailsAdapter = $adapter;
        $this->engagements = $engagements;
        $this->conversions = $conversions;
        $this->logger = $loggerStrategy;
        $this->mappings = $mappings;
        $this->opportunityLocator = $opportunityLocator;
        $this->visitorLocators = $visitorLocators;
    }

    /**
     * Locates the opportunity associated with a WooCommerce order.
     *
     * Retrieves the user ID from the order and uses visitor opportunity locators to identify
     * the corresponding opportunity, if one exists.
     *
     * @param int $orderId The WooCommerce order ID.
     * @return Opportunity|null Returns the located opportunity, or null if no opportunity is found.
     */
    public function locateOpportunity($orderId): ?Opportunity
    {
        $userId = (new \WC_Order($orderId))->get_user_id();
        return $this->opportunityLocator->locateUsing(...$this->visitorLocators->build($userId));
    }

    protected function orderHasTransaction(int $orderId)
    {
        try {
            $this->mappings->getByExternalId($orderId, 'wc_order', 'transaction');
            return true;
        } catch (RecordNotFoundException $e) {
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
        }

        return false;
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

        $opportunity = $this->locateOpportunity($orderId);

        if (!$opportunity) {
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

        return new SaleTriggered($opportunity->getId(), $transactionDetails, 'wc', $orderId, 'wc_order');
    }
}