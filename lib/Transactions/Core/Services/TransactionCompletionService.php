<?php

namespace Siren\Transactions\Core\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Commerce\Events\TransactionCompleted;
use Siren\Mappings\Core\Datastores\Mapping\Interfaces\MappingDatastore;
use Siren\Transactions\Core\Datastores\Transaction\Interfaces\TransactionDatastore;
use Siren\Transactions\Core\Models\Transaction;

/**
 * Announces that a transaction is complete, meaning the money has been taken.
 *
 * TransactionCompleted drives program auto-approval and the
 * `transaction.completed` webhook. The WordPress integrations broadcast it
 * from the store's own "order paid" hook. Sources that only ever report a
 * paid sale, which are the sale ingest endpoint, the inbound webhook sources
 * and a transaction an admin enters by hand, have no later hook to wait for,
 * so they announce completion through this service as soon as the sale is
 * recorded.
 *
 * It is deliberately not called from TransactionCreateService. On WordPress a
 * transaction is created when the order is placed, which can be before it is
 * paid.
 */
class TransactionCompletionService
{
    public function __construct(
        protected MappingDatastore $mappings,
        protected TransactionDatastore $transactions,
        protected EventStrategy $events,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * Broadcasts TransactionCompleted for the transaction.
     */
    public function complete(Transaction $transaction): void
    {
        $this->events->broadcast(new TransactionCompleted($transaction));
    }

    /**
     * Finds the transaction recorded for an external order.
     *
     * @param int|string|null $externalId The order id in the source system.
     * @param string|null $externalType The mapping type, such as `shopify_order`.
     */
    public function findByBinding(int|string|null $externalId, ?string $externalType): ?Transaction
    {
        if ($externalId === null || $externalId === '' || $externalType === null || $externalType === '') {
            return null;
        }

        try {
            $mapping = $this->mappings->getByExternalId((string) $externalId, $externalType, 'transaction');
            $transaction = $this->transactions->find($mapping->getLocalId());
        } catch (RecordNotFoundException $e) {
            return null;
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
            return null;
        }

        return $transaction instanceof Transaction ? $transaction : null;
    }

    /**
     * Broadcasts TransactionCompleted for the transaction recorded for an
     * external order, when there is one.
     *
     * @return Transaction|null The completed transaction, or null when the order has none.
     */
    public function completeForBinding(int|string|null $externalId, ?string $externalType): ?Transaction
    {
        $transaction = $this->findByBinding($externalId, $externalType);

        if ($transaction !== null) {
            $this->complete($transaction);
        }

        return $transaction;
    }
}
