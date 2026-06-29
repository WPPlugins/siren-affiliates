<?php

namespace Siren\WordPress\Extensions\LifterLMS\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Commerce\Events\RefundTriggered;
use Siren\Mappings\Core\Datastores\Mapping\Interfaces\MappingDatastore;
use Siren\Transactions\Core\Datastores\Transaction\Interfaces\TransactionDatastore;
use Siren\Transactions\Core\Models\Transaction;

class TransactionRefundTransformerService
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

    public function createRefundEventForOrder($order): ?RefundTriggered
    {
        $orderId = $order->id;

        try {
            $mapping = $this->mappings->getByExternalId($orderId, 'llms_order','transaction');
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