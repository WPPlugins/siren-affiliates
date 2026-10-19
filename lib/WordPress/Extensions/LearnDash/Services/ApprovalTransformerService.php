<?php

namespace Siren\WordPress\Extensions\LearnDash\Services;

use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Commerce\Events\TransactionCompleted;
use Siren\Transactions\Core\Interfaces\OrderTransactionLocator;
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
    protected OrderTransactionLocator $orderTransactions;
    protected LoggerStrategy $logger;

    public function __construct(
        OrderTransactionLocator $orderTransactions,
        LoggerStrategy     $loggerStrategy
    ) {
        $this->orderTransactions = $orderTransactions;
        $this->logger = $loggerStrategy;
    }

    /**
     * Retrieves the Siren transaction mapped to the LearnDash transaction.
     *
     * @param int $transactionId The LearnDash transaction post ID.
     * @return Transaction|null
     */
    protected function getTransactionForId(int $transactionId): ?Transaction
    {
        return $this->orderTransactions->findForOrder($transactionId, 'ld_transaction');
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
