<?php

namespace Siren\WordPress\Extensions\EDD\Transformers;

use Siren\Commerce\Events\TransactionCompleted;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Transactions\Core\Interfaces\OrderTransactionLocator;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Transactions\Core\Models\Transaction;

class TransactionCompletedTransformer
{
    protected OrderTransactionLocator     $orderTransactions;
    protected LoggerStrategy       $logger;
    protected EventStrategy        $event;

    public function __construct(
      EventStrategy $event,
      OrderTransactionLocator $orderTransactions,
      LoggerStrategy $loggerStrategy
    ) {
        $this->event = $event;
        $this->logger = $loggerStrategy;
        $this->orderTransactions = $orderTransactions;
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
        return $this->orderTransactions->findForOrder($orderId, 'edd_order');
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