<?php

namespace Siren\WordPress\Extensions\NorthCommerce\Transformers;

use NorthCommerce\Db\Collections\PaymentStatuses;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Commerce\Events\TransactionCompleted;
use Siren\Mappings\Core\Datastores\Mapping\MappingDatastore;
use Siren\Transactions\Core\Datastores\Transaction\TransactionDatastore;
use Siren\WordPress\Extensions\LifterLMS\Services\TransactionTransformerService;
use Siren\Transactions\Core\Models\Transaction;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;

class TransactionCompletedTransformer
{
    protected MappingDatastore              $mappings;
    protected LoggerStrategy                $logger;
    protected TransactionDatastore          $transactions;
    protected EventStrategy                 $event;
    protected TransactionTransformerService $transformerService;

    public function __construct(
      TransactionTransformerService $transformerService,
      EventStrategy $event,
      MappingDatastore $mappingDatastore,
      LoggerStrategy $loggerStrategy,
      TransactionDatastore $transactions
    ) {
        $this->transformerService = $transformerService;
        $this->event = $event;
        $this->transactions = $transactions;
        $this->logger = $loggerStrategy;
        $this->mappings = $mappingDatastore;
    }

    protected function getOrderTransaction(string $orderId) : ?Transaction
    {
        try {
            $mapping = $this->mappings->getByExternalId($orderId, 'nc_order', 'transaction');

            return $this->transactions->find($mapping->getLocalId());
        } catch (RecordNotFoundException $e) {
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
        }

        return null;
    }

    /**
     * Transforms a NorthCommerce database update event into a TransactionCompleted event when an order's payment status changes to paid.
     *
     * @param mixed $event The database event data.
     * @param string $table The name of the database table being updated.
     * @param array $old The previous record state before the update.
     * @param array $new The new record state after the update.
     * @param array $processed The processed record data containing the order ID.
     * @return TransactionCompleted|null The TransactionCompleted event if payment status changed to paid, null otherwise.
     */
    public function getTransactionCompletedEvent($event, $table, $old, $new, $processed) : ?TransactionCompleted
    {
        if ($table !== 'orders') {
            return null;
        }

        $oldPaymentStatusId = Arr::get($old, 'payment_status_id');
        $newPaymentStatusId = Arr::get($new, 'payment_status_id');

        // Proceed further only if old & new payment statuses are different and new payment status is set to paid.
        if (($oldPaymentStatusId === $newPaymentStatusId) || $newPaymentStatusId !== PaymentStatuses::paid()->id) {
            return null;
        }

        $orderId = Arr::get($processed, 'id');

        /** @var Transaction $transaction */
        $transaction = $this->getOrderTransaction($orderId);

        if (! $transaction) {
            return null;
        }

        return new TransactionCompleted($transaction);
    }
}