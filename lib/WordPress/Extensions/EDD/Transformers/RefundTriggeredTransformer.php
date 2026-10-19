<?php

namespace Siren\WordPress\Extensions\EDD\Transformers;

use Siren\Commerce\Events\RefundTriggered;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Transactions\Core\Interfaces\OrderTransactionLocator;
use Siren\Transactions\Core\Models\Transaction;

class RefundTriggeredTransformer
{
    protected OrderTransactionLocator     $orderTransactions;
    protected LoggerStrategy       $logger;

    public function __construct(
      OrderTransactionLocator $orderTransactions,
      LoggerStrategy $loggerStrategy
    ) {
        $this->logger = $loggerStrategy;
        $this->orderTransactions = $orderTransactions;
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

        $transaction = $this->orderTransactions->findForOrder($orderId, 'edd_order');

        return $transaction === null ? null : new RefundTriggered($transaction);
    }
}