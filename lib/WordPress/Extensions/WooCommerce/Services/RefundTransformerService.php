<?php

namespace Siren\WordPress\Extensions\WooCommerce\Services;

use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Commerce\Adapters\FloatToIntPriceAdapter;
use Siren\Commerce\Events\PartialRefundReceived;
use Siren\Commerce\Interfaces\CurrencyProviderService;
use Siren\Commerce\Models\Currency;
use Siren\Commerce\Models\RefundDetails;
use Siren\Commerce\Models\RefundedLine;
use Siren\Transactions\Core\Interfaces\OrderTransactionLocator;
use Siren\WordPress\Extensions\WooCommerce\Adapters\OrderToTransactionDetailsAdapter;

/**
 * Refunds of part of a WooCommerce order.
 *
 * WooCommerce raises `woocommerce_order_partially_refunded` for each refund
 * that leaves something of the order unrefunded, with the order id and the
 * refund's id. The refund is its own order, whose line items name the order
 * line each one refunds (`_refunded_item_id`), with a negative quantity and
 * total. Siren records the sale's product lines with that order line id as
 * their `lineId`, so the refund names the lines it gives back. A sale
 * recorded before Siren kept that id is matched by the product's SKU, and
 * failing that the refund's money is spread over the order.
 *
 * A refund that refunds what is left of the order raises
 * `woocommerce_order_fully_refunded` instead, and moves the order to
 * refunded. That status change is the refund of the whole order, which
 * {@see TransactionLocatorService::createRefundEventForOrder()} handles, so
 * it is not handled here too.
 *
 * Amounts are read in the store currency, the one the sale's lines were
 * recorded in. A line's amount is its refunded total without tax. Refunded
 * shipping and fees are named as lines too. The tax the refund gave back is
 * in the refund's amount, and Siren takes it off the order's tax line.
 *
 * @see \Siren\Transactions\Engine\Core\Listeners\RecordPartialRefundLines
 */
class RefundTransformerService
{
    /** The source a WooCommerce refund names. */
    public const SOURCE = 'wc';

    public function __construct(
        protected OrderTransactionLocator $orderTransactions,
        protected FloatToIntPriceAdapter $priceAdapter,
        protected LoggerStrategy $logger,
        protected ?CurrencyProviderService $currencies = null
    ) {
    }

    /**
     * The refund of part of the order, or null when the order has no
     * recorded sale or the refund cannot be read.
     *
     * @param int|string|mixed $orderId The order id WooCommerce passes.
     * @param int|string|mixed $refundId The refund's id WooCommerce passes.
     */
    public function getPartialRefundEvent($orderId, $refundId): ?PartialRefundReceived
    {
        if (!function_exists('wc_get_order') || !is_numeric($orderId) || !is_numeric($refundId)) {
            return null;
        }

        $transaction = $this->orderTransactions->findForOrder((int) $orderId, 'wc_order');

        if ($transaction === null) {
            return null;
        }

        $order = wc_get_order((int) $orderId);
        $refund = wc_get_order((int) $refundId);

        if (!is_object($refund) || !method_exists($refund, 'get_amount')) {
            $this->logger->warning('A WooCommerce refund could not be read, so it was recorded without its amount.', [
                'orderId' => $orderId,
                'refundId' => $refundId,
            ]);

            return new PartialRefundReceived(
                $transaction,
                self::SOURCE,
                null,
                null,
                'WooCommerce refunded part of the order.',
                new RefundDetails((string) $refundId, null, [], false, self::SOURCE)
            );
        }

        $definition = $this->definition();
        $amount = $this->toMinor($refund->get_amount(), $definition);
        $orderTotal = $order ? $this->toMinor($order->get_total(), $definition) : null;

        return new PartialRefundReceived(
            $transaction,
            self::SOURCE,
            $amount,
            $orderTotal,
            'WooCommerce refunded part of the order.',
            new RefundDetails((string) $refundId, $amount, $this->linesOf($refund, $definition, $order ?: null), false, self::SOURCE)
        );
    }

    /**
     * What one WooCommerce refund gave back, read the way a live partial
     * refund is: its id, its amount and the lines it names, in the store
     * currency. Used to fill in refunds made before Siren wrote refund lines.
     *
     * @param object $refund A WC_Order_Refund.
     * @param object|null $order The WC_Order the refund is for.
     */
    public function refundDetailsOf(object $refund, ?object $order = null): RefundDetails
    {
        $definition = $this->definition();
        $amount = method_exists($refund, 'get_amount') ? $this->toMinor($refund->get_amount(), $definition) : null;
        $id = method_exists($refund, 'get_id') ? (string) $refund->get_id() : null;

        return new RefundDetails($id, $amount, $this->linesOf($refund, $definition, $order), false, self::SOURCE);
    }

    /**
     * The order lines the refund names: its products, and the shipping and
     * fees it gave back, so a refund of shipping alone comes off the order's
     * shipping line and not its products.
     *
     * Siren records an order's shipping as one line under the id of its first
     * shipping item, so a refunded shipping item is named by that id. Shipping
     * and fees give back money and no units.
     *
     * @param object $refund A WC_Order_Refund.
     * @param object|null $order The WC_Order the refund is for.
     * @return RefundedLine[]
     */
    protected function linesOf(object $refund, ?Currency $definition, ?object $order = null): array
    {
        if (!method_exists($refund, 'get_items')) {
            return [];
        }

        $lines = [];
        $shippingLineId = $order === null ? null : OrderToTransactionDetailsAdapter::shippingLineId($order);

        foreach ($refund->get_items(['line_item', 'shipping', 'fee']) as $item) {
            if (!is_object($item) || !method_exists($item, 'get_meta')) {
                continue;
            }

            $refundedItemId = $item->get_meta('_refunded_item_id');

            if (!is_numeric($refundedItemId) || (int) $refundedItemId <= 0) {
                continue;
            }

            $type = method_exists($item, 'get_type') ? (string) $item->get_type() : 'line_item';

            if ($type === 'shipping' || $type === 'fee') {
                $money = abs($this->toMinor(method_exists($item, 'get_total') ? $item->get_total() : 0, $definition));

                if ($money > 0) {
                    $lineId = $type === 'shipping' && $shippingLineId !== null ? $shippingLineId : (string) (int) $refundedItemId;
                    $lines[] = new RefundedLine($lineId, 0, $money);
                }

                continue;
            }

            $product = method_exists($item, 'get_product') ? $item->get_product() : null;
            $sku = is_object($product) && method_exists($product, 'get_sku') ? (string) $product->get_sku() : '';

            $lines[] = new RefundedLine(
                (string) (int) $refundedItemId,
                (int) abs((float) (method_exists($item, 'get_quantity') ? $item->get_quantity() : 0)),
                abs($this->toMinor(method_exists($item, 'get_total') ? $item->get_total() : 0, $definition)),
                null,
                $sku !== '' ? $sku : null
            );
        }

        return $lines;
    }

    protected function definition(): ?Currency
    {
        if ($this->currencies === null || !function_exists('get_woocommerce_currency')) {
            return null;
        }

        return $this->currencies->resolveCurrency((string) get_woocommerce_currency());
    }

    /**
     * @param mixed $amount A WooCommerce amount, such as "12.50".
     */
    protected function toMinor($amount, ?Currency $definition): int
    {
        return $this->priceAdapter->toInt(abs((float) $amount), $definition);
    }
}
