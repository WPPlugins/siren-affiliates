<?php

namespace Siren\WordPress\Extensions\WooCommerce\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Commerce\Events\RefundTriggered;
use Siren\Mappings\Core\Datastores\Mapping\Interfaces\MappingDatastore;
use Siren\Transactions\Core\Datastores\Transaction\Interfaces\TransactionDatastore;
use Siren\Transactions\Core\Models\Transaction;

class TransactionLocatorService
{
    protected MappingDatastore $mappings;
    protected TransactionDatastore $transactions;
    protected LoggerStrategy $logger;

    public function __construct(MappingDatastore $mappingDatastore, TransactionDatastore $transactions, LoggerStrategy $loggerStrategy)
    {
        $this->logger = $loggerStrategy;
        $this->transactions = $transactions;
        $this->mappings = $mappingDatastore;
    }

    /**
     * Create a refund event for an order.
     *
     * @param $orderId
     * @return RefundTriggered|null
     */
    public function createRefundEventForOrder($orderId): ?RefundTriggered
    {
        // Find out if the order is an order object or an order ID.
        $orderId = WC()->order_factory->get_order_id($orderId);

        if (!$orderId) {
            return null;
        }

        try {
            $mapping = $this->mappings->getByExternalId($orderId, 'wc_order', 'transaction');
            /** @var Transaction $transaction */
            $transaction = $this->transactions->find($mapping->getLocalId());
            return new RefundTriggered($transaction);
        } catch (RecordNotFoundException $e) {
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
        }

        return null;
    }
}