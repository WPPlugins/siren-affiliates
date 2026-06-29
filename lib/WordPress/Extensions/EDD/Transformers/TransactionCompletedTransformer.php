<?php

namespace Siren\WordPress\Extensions\EDD\Transformers;

use Siren\Commerce\Events\TransactionCompleted;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Mappings\Core\Datastores\Mapping\Interfaces\MappingDatastore;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Transactions\Core\Datastores\Transaction\Interfaces\TransactionDatastore;
use Siren\Transactions\Core\Models\Transaction;

class TransactionCompletedTransformer
{
    protected MappingDatastore     $mappings;
    protected LoggerStrategy       $logger;
    protected TransactionDatastore $transactions;
    protected EventStrategy        $event;

    public function __construct(
      EventStrategy $event,
      MappingDatastore $mappingDatastore,
      LoggerStrategy $loggerStrategy,
      TransactionDatastore $transactions
    ) {
        $this->event = $event;
        $this->transactions = $transactions;
        $this->logger = $loggerStrategy;
        $this->mappings = $mappingDatastore;
    }

    /**
     * Get transaction.
     *
     * @param int $orderId
     *
     * @return \Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel|null
     */
    protected function getOrderTransaction(int $orderId)
    {
        try {
            $mapping = $this->mappings->getByExternalId($orderId, 'edd_order', 'transaction');

            return $this->transactions->find($mapping->getLocalId());
        } catch (RecordNotFoundException $e) {
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
        }

        return null;
    }

    /**
     * Initialise TransactionCompleted event for valid transaction.
     *
     * @param int           $orderId
     * @param \EDD_Payment  $payment
     * @param \EDD_Customer $customer
     *
     * @return TransactionCompleted|null
     */
    public function getTransactionCompletedEvent(
      int $orderId,
      \EDD_Payment $payment,
      \EDD_Customer $customer
    ) : ?TransactionCompleted {
        /** @var Transaction $transaction */
        $transaction = $this->getOrderTransaction($orderId);

        if (! $transaction) {
            return null;
        }

        return new TransactionCompleted($transaction);
    }
}