<?php

namespace Siren\WordPress\Extensions\WooCommerce\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Commerce\Events\TransactionCompleted;
use Siren\Mappings\Core\Datastores\Mapping\Interfaces\MappingDatastore;
use Siren\Transactions\Core\Datastores\Transaction\Interfaces\TransactionDatastore;
use Siren\Transactions\Core\Models\Transaction;

class ApprovalTransformerService
{
    protected MappingDatastore $mappings;
    protected LoggerStrategy $logger;
    protected TransactionDatastore $transactions;
    protected EventStrategy $event;
    protected TransactionTransformerService $transformerService;

    public function __construct(
        TransactionTransformerService $transformerService,
        EventStrategy $event,
        MappingDatastore $mappingDatastore,
        LoggerStrategy $loggerStrategy,
        TransactionDatastore $transactions
    )
    {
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

    /**
     * Creates a TransactionCompleted event for an approved order.
     *
     * Retrieves the transaction associated with the order and generates a completion event,
     * typically used when an order transitions to an approved or completed status.
     *
     * @param int $orderId The WooCommerce order ID.
     * @return TransactionCompleted|null Returns the transaction completed event if a matching transaction exists, or null otherwise.
     */
    public function getTransactionCompletedEvent($orderId): ?TransactionCompleted
    {
        /** @var Transaction $transaction */
        $transaction = $this->getOrderTransaction($orderId);

        if (!$transaction) {
            return null;
        }

        return new TransactionCompleted($transaction);
    }
}