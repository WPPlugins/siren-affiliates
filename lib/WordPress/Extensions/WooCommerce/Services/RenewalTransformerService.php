<?php

namespace Siren\WordPress\Extensions\WooCommerce\Services;

use Automattic\WooCommerce\Admin\Overrides\Order;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Commerce\Events\RenewalTriggered;
use Siren\Conversions\Core\Datastores\Conversion\Interfaces\ConversionDatastore;
use Siren\Conversions\Core\Models\Conversion;
use Siren\Engagements\Core\Datastores\Engagement\Interfaces\EngagementDatastore;
use Siren\Mappings\Core\Datastores\Mapping\Interfaces\MappingDatastore;
use Siren\Opportunities\Core\Interfaces\OpportunityLocatorService;
use Siren\Transactions\Core\Datastores\Transaction\Interfaces\TransactionDatastore;
use Siren\Transactions\Core\Models\Transaction;
use Siren\WordPress\Extensions\WooCommerce\Adapters\OrderToTransactionDetailsAdapter;

class RenewalTransformerService
{
    protected MappingDatastore $mappings;
    protected LoggerStrategy $logger;
    protected TransactionDatastore $transactions;
    protected EventStrategy $event;
    protected TransactionTransformerService $transformerService;
    protected OpportunityLocatorService $opportunityLocator;
    protected ConversionDatastore $conversions;
    protected EngagementDatastore $engagements;
    protected OrderToTransactionDetailsAdapter $detailsAdapter;

    public function __construct(
        TransactionTransformerService    $transformerService,
        EventStrategy                    $event,
        MappingDatastore                 $mappingDatastore,
        LoggerStrategy                   $loggerStrategy,
        TransactionDatastore             $transactions,
        OpportunityLocatorService        $opportunityLocator,
        ConversionDatastore              $conversions,
        EngagementDatastore              $engagements,
        OrderToTransactionDetailsAdapter $adapter
    )
    {
        $this->detailsAdapter = $adapter;
        $this->engagements = $engagements;
        $this->conversions = $conversions;
        $this->opportunityLocator = $opportunityLocator;
        $this->transformerService = $transformerService;
        $this->event = $event;
        $this->transactions = $transactions;
        $this->logger = $loggerStrategy;
        $this->mappings = $mappingDatastore;
    }

    protected function getOrderTransaction(int $orderId)
    {
        try {
            $mapping = $this->mappings->getByExternalId($orderId, 'wc_order', 'transaction');

            return $this->transactions->find($mapping->getLocalId());
        } catch (RecordNotFoundException $e) {
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
        }

        return null;
    }

    protected function getOriginalOrder(\WC_Subscription $subscription): ?Order
    {
        $relatedOrders = $subscription->get_related_orders('all');

        $firstOrder = null;

        foreach ($relatedOrders as $order) {
            if (null === $firstOrder || $order->get_date_created() < $firstOrder->get_date_created()) {
                $firstOrder = $order;
            }
        }

        return $firstOrder;
    }

    protected function orderHasTransaction(int $orderId): bool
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

    protected function getOriginalTransaction($subscription): ?Transaction
    {
        $originalOrder = $this->getOriginalOrder($subscription);

        if (!$originalOrder) {
            return null;
        }

        // Get the mapping
        try {
            $mapping = $this->mappings->getByExternalId($originalOrder->get_id(), 'wc_order', 'transaction');

            /** @var Transaction */
            return $this->transactions->find($mapping->getLocalId());
        } catch (RecordNotFoundException $e) {
            return null;
        }
    }

    /**
     * Creates a RenewalTriggered event for a subscription renewal order if applicable.
     *
     * Locates the original transaction associated with the subscription and generates a renewal event
     * if the renewal order has not already been bound to a transaction, preventing duplicate processing.
     *
     * @param \WC_Subscription $subscription The WooCommerce subscription object.
     * @param int|\WC_Order $orderId The renewal order ID or order object.
     * @return RenewalTriggered|null Returns the renewal event if conditions are met, or null if the order is invalid, has no original transaction, or was already processed.
     */
    public function getTransactionCompletedEvent(\WC_Subscription $subscription, $orderId): ?RenewalTriggered
    {
        // Find out if the order is an order object or an order ID.
        $orderId = WC()->order_factory->get_order_id($orderId);

        if (!$orderId) {
            return null;
        }

        $transaction = $this->getOriginalTransaction($subscription);

        if (!$transaction) {
            return null;
        }

        // Don't trigger a sale if the order has already been bound. This means this already happened.
        if ($this->orderHasTransaction($orderId)) {
            return null;
        }

        return new RenewalTriggered($transaction, $this->detailsAdapter->toArray($orderId), $orderId, 'wc_order');
    }
}