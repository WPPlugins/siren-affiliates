<?php

namespace Siren\WordPress\Extensions\LifterLMS\Services;

use LLMS_Order;
use LLMS_Transaction;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Commerce\Events\RefundTriggered;
use Siren\Transactions\Core\Interfaces\OrderTransactionLocator;
use Siren\Transactions\Core\Models\Transaction;

/**
 * Refunds from LifterLMS.
 *
 * LifterLMS refunds one payment (an `llms_transaction`) at a time. It then
 * sets the order to refunded, and fires `lifterlms_order_status_refunded`
 * only when that changes the order's status. So after a renewal refund has
 * turned the order refunded, refunding the first payment fires no order hook
 * at all. The payment's own hook is the one that always fires, so it carries
 * every payment refund:
 *
 * - The order's first payment is the sale, recorded against the order
 *   (`llms_order`). Its refund refunds the sale.
 * - A later payment is a renewal, recorded against the payment
 *   (`llms_transaction`, see {@see RenewalTransformerService}). Its refund
 *   refunds that renewal.
 *
 * `lifterlms_order_status_refunded` refunds the sale only when no payment on
 * the order was refunded, which is an order set to refunded by hand. Any
 * other time a payment's refund already raised it. Exactly one of the two
 * raises each refund, since a second RefundTriggered for the same
 * transaction would take its value off the metrics again.
 */
class TransactionRefundTransformerService
{
    protected OrderTransactionLocator $orderTransactions;
    protected LoggerStrategy $logger;

    public function __construct(OrderTransactionLocator $orderTransactions, LoggerStrategy $loggerStrategy)
    {
        $this->logger = $loggerStrategy;
        $this->orderTransactions = $orderTransactions;
    }

    /**
     * The sale's refund for an order set to refunded with no payment
     * refunded, or null when a payment's refund already raised it.
     *
     * @param LLMS_Order|mixed $order The order LifterLMS passes to `lifterlms_order_status_refunded`.
     */
    public function createRefundEventForOrder($order): ?RefundTriggered
    {
        if (!$order instanceof LLMS_Order || $this->hasRefundedPayment($order)) {
            return null;
        }

        return $this->refundOf($this->orderTransactions->findForOrder((int) $order->get('id'), RenewalTransformerService::ORDER_TYPE));
    }

    /**
     * The refund a refunded payment raises: the sale's for the order's first
     * payment, the renewal's for a later one.
     *
     * @param LLMS_Transaction|mixed $transaction The transaction LifterLMS passes to `lifterlms_transaction_status_refunded`.
     */
    public function createRefundEventForTransaction($transaction): ?RefundTriggered
    {
        if (!$transaction instanceof LLMS_Transaction) {
            return null;
        }

        $order = $transaction->get_order();
        $paymentId = (int) $transaction->get('id');

        if (RenewalTransformerService::isLaterPayment($order, $paymentId)) {
            return $this->refundOf($this->orderTransactions->findForOrder($paymentId, RenewalTransformerService::TRANSACTION_TYPE));
        }

        return $this->refundOf($this->orderTransactions->findForOrder((int) $order->get('id'), RenewalTransformerService::ORDER_TYPE));
    }

    /**
     * Whether LifterLMS refunded any payment on the order.
     */
    protected function hasRefundedPayment(LLMS_Order $order): bool
    {
        return $order->get_transactions(['status' => 'llms-txn-refunded', 'per_page' => 1])['count'] > 0;
    }

    /**
     * A refund of the transaction, or null when there is none or it was
     * already refunded here. A transaction that stands for Siren Cloud's is
     * never cancelled here, so Cloud's refund handling decides for it.
     */
    protected function refundOf(?Transaction $transaction): ?RefundTriggered
    {
        if ($transaction === null || $transaction->getStatus() === 'cancelled') {
            return null;
        }

        return new RefundTriggered($transaction);
    }
}
