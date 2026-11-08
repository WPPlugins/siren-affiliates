<?php

namespace Siren\WordPress\Extensions\WooCommerce\Services;

use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Commerce\Events\RefundTriggered;
use Siren\Commerce\Models\RefundDetails;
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
     * Create a refund event for an order: refunded, cancelled, failed after
     * completing, or trashed.
     *
     * The event names the order's newest refund, when it has one, so the
     * note on the transaction names it. Whatever the order has left is
     * recorded as refunded. The order's status says how it ended.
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

        return $transaction === null ? null : new RefundTriggered($transaction, new RefundDetails($this->newestRefundId($orderId), null, [], false, RefundTransformerService::SOURCE, $this->kindOf($orderId)));
    }

    /**
     * How the order ended, read from the status WooCommerce just gave it.
     * A failed or trashed order has no kind, since neither says what became
     * of the money.
     *
     * @param int|string $orderId
     */
    protected function kindOf($orderId): ?string
    {
        $order = function_exists('wc_get_order') ? wc_get_order((int) $orderId) : null;
        $status = is_object($order) && method_exists($order, 'get_status') ? $order->get_status() : null;

        return match ($status) {
            'refunded' => RefundDetails::KIND_REFUND,
            'cancelled' => RefundDetails::KIND_CANCELLED,
            default => null,
        };
    }

    /**
     * The id of the order's newest refund, or null when it has none, as an
     * order cancelled or trashed without a refund.
     *
     * @param int|string $orderId
     */
    protected function newestRefundId($orderId): ?string
    {
        if (!function_exists('wc_get_order')) {
            return null;
        }

        $order = wc_get_order((int) $orderId);

        if (!is_object($order) || !method_exists($order, 'get_refunds')) {
            return null;
        }

        // WooCommerce lists an order's refunds newest first.
        $refunds = $order->get_refunds();
        $newest = is_array($refunds) ? reset($refunds) : false;

        return is_object($newest) && method_exists($newest, 'get_id') && (int) $newest->get_id() > 0 ? (string) $newest->get_id() : null;
    }
}