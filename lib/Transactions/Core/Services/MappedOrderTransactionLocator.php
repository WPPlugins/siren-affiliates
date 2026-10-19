<?php

namespace Siren\Transactions\Core\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Mappings\Core\Datastores\Mapping\Interfaces\MappingDatastore;
use Siren\Transactions\Core\Datastores\Transaction\Interfaces\TransactionDatastore;
use Siren\Transactions\Core\Interfaces\OrderTransactionLocator;
use Siren\Transactions\Core\Models\Transaction;

/**
 * Finds an order's transaction through the mappings the engine wrote when it
 * recorded the sale. A read failure is logged and counts as none found.
 */
class MappedOrderTransactionLocator implements OrderTransactionLocator
{
    public function __construct(
        protected MappingDatastore $mappings,
        protected TransactionDatastore $transactions,
        protected LoggerStrategy $logger
    ) {
    }

    public function findForOrder(int|string $orderId, string $orderType): ?Transaction
    {
        try {
            $mapping = $this->mappings->getByExternalId($orderId, $orderType, 'transaction');
            $transaction = $this->transactions->find($mapping->getLocalId());

            return $transaction instanceof Transaction ? $transaction : null;
        } catch (RecordNotFoundException $e) {
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
        }

        return null;
    }
}
