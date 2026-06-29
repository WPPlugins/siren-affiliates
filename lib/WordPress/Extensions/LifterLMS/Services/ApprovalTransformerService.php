<?php

namespace Siren\WordPress\Extensions\LifterLMS\Services;

use DateTime;
use LLMS_Order;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Commerce\Events\TransactionCompleted;
use Siren\Mappings\Core\Datastores\Mapping\Interfaces\MappingDatastore;
use Siren\Transactions\Core\Datastores\Transaction\Interfaces\TransactionDatastore;
use Siren\Transactions\Core\Models\Transaction;
use Siren\WordPress\Extensions\WooCommerce\Services\TransactionTransformerService;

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
            $mapping = $this->mappings->getByExternalId($orderId, 'llms_order', 'transaction');

            return $this->transactions->find($mapping->getLocalId());
        } catch (RecordNotFoundException $e) {
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
        }

        return null;
    }

    public function getTransactionCompletedEvent($order): ?TransactionCompleted
    {

        if($order->is_recurring()) {
            $transactions = $order->get_transactions();

            if(Arr::get($transactions, 'count') > 0) {
                return null;
            }
        }

        /** @var Transaction $transaction */
        $transaction = $this->getOrderTransaction($order->id);

        if (!$transaction) {
            return null;
        }

        return new TransactionCompleted($transaction);
    }
}