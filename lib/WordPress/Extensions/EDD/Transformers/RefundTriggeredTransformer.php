<?php

namespace Siren\WordPress\Extensions\EDD\Transformers;

use Siren\Commerce\Events\RefundTriggered;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Mappings\Core\Datastores\Mapping\MappingDatastore;
use Siren\Transactions\Core\Datastores\Transaction\TransactionDatastore;
use Siren\Transactions\Core\Models\Transaction;

class RefundTriggeredTransformer
{
    protected MappingDatastore     $mappings;
    protected TransactionDatastore $transactions;
    protected LoggerStrategy       $logger;

    public function __construct(
      MappingDatastore $mappingDatastore,
      TransactionDatastore $transactions,
      LoggerStrategy $loggerStrategy
    ) {
        $this->logger = $loggerStrategy;
        $this->transactions = $transactions;
        $this->mappings = $mappingDatastore;
    }

    /**
     * Creates a RefundTriggered event for an EDD payment refund.
     *
     * Retrieves the transaction associated with the EDD payment and generates a refund event
     * when the payment is refunded in Easy Digital Downloads.
     *
     * @param \EDD_Payment $payment The EDD payment object being refunded.
     * @return RefundTriggered|null Returns the refund event if a matching transaction exists, or null if no transaction mapping is found or a datastore error occurs.
     */
    public function getRefundTriggeredEvent(\EDD_Payment $payment) : ?RefundTriggered
    {
        $orderId = $payment->ID;

        try {
            $mapping = $this->mappings->getByExternalId($orderId, 'edd_order', 'transaction');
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