<?php

namespace Siren\WordPress\Extensions\NorthCommerce\Transformers;

use NorthCommerce\Db\Collections\PaymentStatuses;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Commerce\Events\TransactionCompleted;
use Siren\Transactions\Core\Interfaces\OrderTransactionLocator;
use Siren\Transactions\Core\Models\Transaction;

class TransactionCompletedTransformer
{
    protected OrderTransactionLocator $orderTransactions;
    protected LoggerStrategy $logger;
    protected EventStrategy $event;

    public function __construct(
      EventStrategy $event,
      OrderTransactionLocator $orderTransactions,
      LoggerStrategy $loggerStrategy
    ) {
        $this->event = $event;
        $this->logger = $loggerStrategy;
        $this->orderTransactions = $orderTransactions;
    }

    protected function getOrderTransaction(string $orderId) : ?Transaction
    {
        return $this->orderTransactions->findForOrder($orderId, 'nc_order');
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