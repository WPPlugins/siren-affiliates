<?php

namespace Siren\WordPress\Extensions\WooCommerce\Services;

use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Commerce\Events\RefundTriggered;
use Siren\Transactions\Core\Interfaces\OrderTransactionLocator;
use Siren\Transactions\Core\Models\Transaction;

class TransactionLocatorService
{
    protected OrderTransactionLocator $orderTransactions;
    protected LoggerStrategy $logger;

    public function __construct(OrderTransactionLocator $orderTransactions, LoggerStrategy $loggerStrategy)
    {
        $this->logger = $loggerStrategy;
        $this->orderTransactions = $orderTransactions;
    }

    /**
     * Create a refund event for an order.
     *
     * @param $orderId
     * @return RefundTriggered|null
     */
    public function createRefundEventForOrder($orderId): ?RefundTriggered
    {
        // Find out if the order is an order object or an order ID.
        $orderId = WC()->order_factory->get_order_id($orderId);

        if (!$orderId) {
            return null;
        }

        $transaction = $this->orderTransactions->findForOrder($orderId, 'wc_order');

        return $transaction === null ? null : new RefundTriggered($transaction);
    }
}