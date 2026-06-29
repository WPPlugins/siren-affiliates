<?php

namespace Siren\WordPress\Extensions\LearnDash\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Commerce\Events\TransactionCompleted;
use Siren\Mappings\Core\Datastores\Mapping\Interfaces\MappingDatastore;
use Siren\Transactions\Core\Datastores\Transaction\Interfaces\TransactionDatastore;
use Siren\Transactions\Core\Models\Transaction;

/**
 * Transforms a LearnDash transaction into a Siren TransactionCompleted event.
 *
 * This fires on the same hook as TransactionTransformerService (learndash_transaction_created),
 * so it relies on the SaleTriggered event having already created the Siren transaction mapping.
 *
 * @see \Siren\WordPress\Extensions\LifterLMS\Services\ApprovalTransformerService
 */
class ApprovalTransformerService
{
    protected MappingDatastore $mappings;
    protected LoggerStrategy $logger;
    protected TransactionDatastore $transactions;

    public function __construct(
        MappingDatastore   $mappingDatastore,
        LoggerStrategy     $loggerStrategy,
        TransactionDatastore $transactions
    ) {
        $this->mappings = $mappingDatastore;
        $this->logger = $loggerStrategy;
        $this->transactions = $transactions;
    }

    /**
     * Retrieves the Siren transaction mapped to the LearnDash transaction.
     *
     * @param int $transactionId The LearnDash transaction post ID.
     * @return Transaction|null
     */
    protected function getTransactionForId(int $transactionId): ?Transaction
    {
        try {
            $mapping = $this->mappings->getByExternalId($transactionId, 'ld_transaction', 'transaction');
            /** @var Transaction $transaction */
            return $this->transactions->find($mapping->getLocalId());
        } catch (RecordNotFoundException $e) {
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
        }

        return null;
    }

    /**
     * Creates a TransactionCompleted event for the given LearnDash transaction.
     *
     * @param int $transactionId The LearnDash transaction post ID.
     * @return TransactionCompleted|null Returns null if no Siren transaction mapping is found.
     */
    public function getTransactionCompletedEvent(int $transactionId): ?TransactionCompleted
    {
        $transaction = $this->getTransactionForId($transactionId);

        if (!$transaction) {
            return null;
        }

        return new TransactionCompleted($transaction);
    }
}
