<?php

namespace Siren\WordPress\Extensions\WooCommerce\Services;

use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Commerce\Events\TransactionCompleted;
use Siren\Transactions\Core\Interfaces\OrderTransactionLocator;
use Siren\Transactions\Core\Models\Transaction;

class ApprovalTransformerService
{
    protected OrderTransactionLocator $orderTransactions;
    protected LoggerStrategy $logger;
    protected EventStrategy $event;
    protected TransactionTransformerService $transformerService;

    public function __construct(
        TransactionTransformerService $transformerService,
        EventStrategy $event,
        OrderTransactionLocator $orderTransactions,
        LoggerStrategy $loggerStrategy
    )
    {
        $this->transformerService = $transformerService;
        $this->event = $event;
        $this->logger = $loggerStrategy;
        $this->orderTransactions = $orderTransactions;
    }

    protected function getOrderTransaction(int $orderId)
    {
        return $this->orderTransactions->findForOrder($orderId, 'wc_order');
    }

    /**
     * Creates a TransactionCompleted event for an approved order.
     *
     * Retrieves the transaction associated with the order and generates a completion event,
     * typically used when an order transitions to an approved or completed status.
     *
     * @param int $orderId The WooCommerce order ID.
     * @return TransactionCompleted|null Returns the transaction completed event if a matching transaction exists, or null otherwise.
     */
    public function getTransactionCompletedEvent($orderId): ?TransactionCompleted
    {
        /** @var Transaction $transaction */
        $transaction = $this->getOrderTransaction($orderId);

        if (!$transaction) {
            return null;
        }

        return new TransactionCompleted($transaction);
    }
}