<?php

namespace Siren\WordPress\Extensions\LifterLMS\Services;

use LLMS_Order;
use LLMS_Transaction;
use Siren\Commerce\Events\RenewalTriggered;
use Siren\Transactions\Core\Interfaces\OrderSaleHistory;
use Siren\Transactions\Core\Interfaces\OrderTransactionLocator;
use Siren\WordPress\Extensions\LifterLMS\Factories\LifterProductToTransactionDetailFactory;

/**
 * Raises a renewal for each later payment on a LifterLMS recurring order.
 *
 * A LifterLMS order with a recurring access plan, such as a monthly
 * membership, keeps one order for its whole life. Each payment on it is its
 * own transaction (an `llms_transaction` post), and LifterLMS fires
 * `lifterlms_transaction_status_succeeded` with that transaction when the
 * payment goes through, the first one and every later one alike.
 *
 * The order's first payment is the sale, recorded against the order
 * (`llms_order`). Every later payment renews it: the renewal names the
 * order's sale as the original, and the payment's transaction as the
 * renewal (`llms_transaction`), so a refund of that payment reverses only
 * that renewal.
 */
class RenewalTransformerService
{
    /** The mapping type of the sale, recorded against the order. */
    public const ORDER_TYPE = 'llms_order';

    /** The mapping type of a renewal, recorded against the payment's transaction. */
    public const TRANSACTION_TYPE = 'llms_transaction';

    /**
     * Transaction statuses of a payment LifterLMS took. A refunded payment
     * was still taken, so a refunded first payment stays the first.
     */
    public const TAKEN_STATUSES = ['llms-txn-succeeded', 'llms-txn-refunded'];

    public function __construct(
        protected OrderTransactionLocator $orderTransactions,
        protected OrderSaleHistory $sales,
        protected LifterProductToTransactionDetailFactory $details
    ) {
    }

    /**
     * The renewal a succeeded payment raises, or null when the payment is
     * not a renewal, was already raised, or renews a sale Siren never
     * recorded.
     *
     * @param LLMS_Transaction|mixed $transaction The transaction LifterLMS passes to `lifterlms_transaction_status_succeeded`.
     */
    public function getRenewalTriggeredEvent($transaction): ?RenewalTriggered
    {
        if (!$transaction instanceof LLMS_Transaction) {
            return null;
        }

        $order = $transaction->get_order();

        if (!$order->is_recurring() || $order->is_legacy()) {
            return null;
        }

        $transactionId = (int) $transaction->get('id');

        if (!$this->isLaterPayment($order, $transactionId)) {
            return null;
        }

        if ($this->sales->hasSale($transactionId, self::TRANSACTION_TYPE)) {
            return null;
        }

        $original = $this->orderTransactions->findForOrder((int) $order->get('id'), self::ORDER_TYPE);

        if ($original === null) {
            return null;
        }

        return new RenewalTriggered(
            $original,
            $this->details->toArrayForTransaction($transaction),
            $transactionId,
            self::TRANSACTION_TYPE
        );
    }

    /**
     * Whether the payment came after the order's first one. The first is
     * the order's oldest payment LifterLMS took. Transactions are posts, so
     * the oldest has the lowest id.
     */
    public static function isLaterPayment(LLMS_Order $order, int $transactionId): bool
    {
        $first = self::firstPayment($order);

        return $first !== null && (int) $first->get('id') !== $transactionId;
    }

    /**
     * The order's first payment, or null when LifterLMS took none.
     */
    public static function firstPayment(LLMS_Order $order): ?LLMS_Transaction
    {
        $taken = $order->get_transactions([
            'status' => self::TAKEN_STATUSES,
            'order' => 'ASC',
            'orderby' => 'ID',
            'per_page' => 1,
        ]);

        $transactions = $taken['transactions'];
        $first = reset($transactions);

        return $first instanceof LLMS_Transaction ? $first : null;
    }
}
