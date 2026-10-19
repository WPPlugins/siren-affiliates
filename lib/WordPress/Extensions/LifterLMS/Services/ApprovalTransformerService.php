<?php

namespace Siren\WordPress\Extensions\LifterLMS\Services;

use LLMS_Order;
use LLMS_Transaction;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Commerce\Events\TransactionCompleted;
use Siren\Transactions\Core\Interfaces\OrderTransactionLocator;

/**
 * Approves LifterLMS sales and renewals once they are paid.
 *
 * LifterLMS settles an order in one of two ways once a payment succeeds
 * (`LLMS_Controller_Orders::transaction_succeeded()`):
 *
 * - A one-time order moves to `llms-completed`. Its sale completes from
 *   `lifterlms_order_status_completed`, see {@see getTransactionCompletedEvent()}.
 * - An order for a recurring access plan moves to `llms-active` and stays
 *   there, so it never completes. Each of its payments completes from
 *   `lifterlms_transaction_status_succeeded` instead, see
 *   {@see getTransactionCompletedEventForPayment()}. The first payment
 *   completes the sale, recorded against the order (`llms_order`), and each
 *   later payment completes its renewal, recorded against the payment
 *   (`llms_transaction`, see {@see RenewalTransformerService}).
 *
 * Each order type completes from one hook only, so a one-time order, which
 * fires both, completes once.
 */
class ApprovalTransformerService
{
    public function __construct(protected OrderTransactionLocator $orderTransactions)
    {
    }

    /**
     * The completion of a one-time order's sale.
     *
     * A recurring order that took a payment is left alone: its payments
     * complete its sale and renewals as they succeed. One set to completed
     * by hand before any payment still completes its sale.
     *
     * @param LLMS_Order|mixed $order The order LifterLMS passes to `lifterlms_order_status_completed`.
     */
    public function getTransactionCompletedEvent($order): ?TransactionCompleted
    {
        if (!$order instanceof LLMS_Order) {
            return null;
        }

        if ($order->is_recurring() && Arr::get($order->get_transactions(), 'count') > 0) {
            return null;
        }

        $transaction = $this->orderTransactions->findForOrder((int) $order->get('id'), RenewalTransformerService::ORDER_TYPE);

        return $transaction === null ? null : new TransactionCompleted($transaction);
    }

    /**
     * The completion a payment on a recurring order brings: the sale's for
     * the order's first payment, or the renewal's for a later one. Null for
     * a payment on a one-time order, which completes with its order.
     *
     * LifterLMS fires `lifterlms_transaction_status_succeeded` before its own
     * handler moves the order on, and the renewal binding on the same hook
     * runs first, so a later payment's renewal is already recorded here.
     *
     * @param LLMS_Transaction|mixed $transaction The transaction LifterLMS passes to `lifterlms_transaction_status_succeeded`.
     */
    public function getTransactionCompletedEventForPayment($transaction): ?TransactionCompleted
    {
        if (!$transaction instanceof LLMS_Transaction) {
            return null;
        }

        $order = $transaction->get_order();

        if (!$order->is_recurring() || $order->is_legacy()) {
            return null;
        }

        $transactionId = (int) $transaction->get('id');

        $completed = RenewalTransformerService::isLaterPayment($order, $transactionId)
            ? $this->orderTransactions->findForOrder($transactionId, RenewalTransformerService::TRANSACTION_TYPE)
            : $this->orderTransactions->findForOrder((int) $order->get('id'), RenewalTransformerService::ORDER_TYPE);

        return $completed === null ? null : new TransactionCompleted($completed);
    }
}
