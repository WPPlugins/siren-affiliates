<?php

namespace Siren\WordPress\Extensions\EDD\Transformers;

use Siren\Commerce\Adapters\FloatToIntPriceAdapter;
use Siren\Commerce\Events\PartialRefundReceived;
use Siren\Commerce\Events\RefundTriggered;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Commerce\Interfaces\CurrencyProviderService;
use Siren\Commerce\Models\RefundDetails;
use Siren\Transactions\Core\Interfaces\OrderTransactionLocator;
use Siren\Transactions\Core\Models\Transaction;

/**
 * Refunds from Easy Digital Downloads.
 *
 * EDD marks a refunded payment with `edd_post_refund_payment`, which reverses
 * the whole sale. EDD 3 also refunds part of an order: `edd_refund_order`
 * names the order, the refund (an order of its own, with a negative total),
 * and whether the order is now refunded in full. A refund that leaves part of
 * the order is recorded as a refund of that amount. One that refunds what is
 * left is left to `edd_post_refund_payment`, so it is not handled twice.
 *
 * EDD records the sale's lines from the cart, which names no order line ids,
 * so a refund of part of an order is recorded by its amount, spread over the
 * order's lines.
 */
class RefundTriggeredTransformer
{
    /** The source an EDD refund names. */
    public const SOURCE = 'edd';

    protected OrderTransactionLocator     $orderTransactions;
    protected LoggerStrategy       $logger;
    protected ?FloatToIntPriceAdapter $priceAdapter;
    protected ?CurrencyProviderService $currencies;

    /**
     * @param FloatToIntPriceAdapter|null $priceAdapter Reads EDD amounts in minor units. The container always supplies it.
     * @param CurrencyProviderService|null $currencies Resolves the store currency those amounts are in. The container always supplies it.
     */
    public function __construct(
      OrderTransactionLocator $orderTransactions,
      LoggerStrategy $loggerStrategy,
      ?FloatToIntPriceAdapter $priceAdapter = null,
      ?CurrencyProviderService $currencies = null
    ) {
        $this->logger = $loggerStrategy;
        $this->orderTransactions = $orderTransactions;
        $this->priceAdapter = $priceAdapter;
        $this->currencies = $currencies;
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

        return $transaction === null ? null : new RefundTriggered($transaction, new RefundDetails($this->newestRefundId((int) $orderId), null, [], false, self::SOURCE, RefundDetails::KIND_REFUND));
    }

    /**
     * The id of the order's newest refund, itself an EDD 3 order, so Siren
     * can map the refund it records to it. Null before EDD 3 or when the
     * order has no refund order.
     */
    protected function newestRefundId(int $orderId): ?string
    {
        if (!function_exists('edd_get_orders')) {
            return null;
        }

        $refunds = edd_get_orders([
            'parent' => $orderId,
            'type' => 'refund',
            'number' => 1,
            'orderby' => 'id',
            'order' => 'DESC',
        ]);

        $newest = is_array($refunds) ? reset($refunds) : null;
        $id = is_object($newest) && isset($newest->id) ? $newest->id : null;

        return is_numeric($id) && (int) $id > 0 ? (string) (int) $id : null;
    }

    /**
     * The refund of part of an EDD 3 order, or null when the refund covers
     * what is left of the order, the order has no recorded sale, or EDD 3's
     * orders are not there.
     *
     * @param int|string|mixed $orderId The order EDD refunded.
     * @param int|string|mixed $refundId The refund EDD made, itself an order.
     * @param bool|mixed $allRefunded Whether the order is now refunded in full.
     */
    public function getPartialRefundEvent($orderId, $refundId, $allRefunded = false): ?PartialRefundReceived
    {
        if ($allRefunded || !is_numeric($orderId) || !is_numeric($refundId) || !function_exists('edd_get_order')) {
            return null;
        }

        $transaction = $this->orderTransactions->findForOrder((int) $orderId, 'edd_order');

        if ($transaction === null) {
            return null;
        }

        $refund = edd_get_order((int) $refundId);
        $order = edd_get_order((int) $orderId);
        $currency = $this->currencyOf($refund) ?? $this->currencyOf($order);
        $amount = is_object($refund) && isset($refund->total) ? $this->toMinor($refund->total, $currency) : null;
        $orderTotal = is_object($order) && isset($order->total) ? $this->toMinor($order->total, $currency) : null;

        return new PartialRefundReceived(
            $transaction,
            self::SOURCE,
            $amount,
            $orderTotal,
            'Easy Digital Downloads refunded part of the order.',
            new RefundDetails((string) $refundId, $amount, [], false, self::SOURCE)
        );
    }

    /**
     * The money an EDD 3 refund order gave back, in minor units of its own
     * currency, or null when it cannot be read. Used to fill in refunds made
     * before Siren wrote refund lines.
     *
     * @param object $refund An EDD 3 refund order.
     */
    public function amountOf(object $refund): ?int
    {
        return isset($refund->total) ? $this->toMinor($refund->total, $this->currencyOf($refund)) : null;
    }

    /**
     * The currency an EDD 3 order was placed in, or null when it does not say.
     *
     * @param mixed $order An EDD order object.
     */
    protected function currencyOf($order): ?string
    {
        if (!is_object($order)) {
            return null;
        }

        $currency = method_exists($order, 'get_currency') ? $order->get_currency() : ($order->currency ?? null);

        return is_string($currency) && trim($currency) !== '' ? trim($currency) : null;
    }

    /**
     * @param mixed $amount An EDD amount, such as -12.5 for a refund.
     * @param string|null $currency The order's currency. The store currency when null.
     */
    protected function toMinor($amount, ?string $currency = null): ?int
    {
        if (!is_numeric($amount) || $this->priceAdapter === null) {
            return null;
        }

        $currency ??= function_exists('edd_get_currency') ? (string) edd_get_currency() : null;
        $definition = $this->currencies !== null && $currency !== null
            ? $this->currencies->resolveCurrency($currency)
            : null;

        return $this->priceAdapter->toInt(abs((float) $amount), $definition);
    }
}
