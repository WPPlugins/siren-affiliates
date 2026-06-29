<?php

namespace Siren\WordPress\Extensions\NorthCommerce\Transformers;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Commerce\Events\RefundTriggered;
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
     * Transforms a NorthCommerce database update event into a RefundTriggered event for order refunds.
     *
     * @param mixed $event The database event data.
     * @param string $table The name of the database table being updated.
     * @param array $old The previous record state before the update.
     * @param array $new The new record state after the update.
     * @param array $processed The processed record data containing the order ID.
     * @return RefundTriggered|null The RefundTriggered event if the order transaction is found, null otherwise.
     */
    public function getRefundTriggeredEvent($event, $table, $old, $new, $processed) : ?RefundTriggered
    {
        /**
         * TODO LIST 901104481948 Determine how we will handle partial refund and full refund differently.
         *
         * May be we want to introduce `PartialRefundTriggered` Event.
         */
        $orderId = Arr::get($processed, 'id');

        try {
            $mapping = $this->mappings->getByExternalId($orderId, 'nc_order', 'transaction');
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