<?php

namespace Siren\WordPress\Integration\Commerce;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Siren\Commerce\Models\EarlierRefund;
use Siren\Commerce\Models\OrderLineReference;
use Siren\Commerce\Models\OrderRefundHistory;
use Siren\Commerce\Models\RefundDetails;
use Siren\Transactions\Core\Interfaces\HistoricalOrderRefunds;
use Siren\WordPress\Extensions\EDD\Transformers\RefundTriggeredTransformer;
use Siren\WordPress\Extensions\WooCommerce\Adapters\OrderToTransactionDetailsAdapter;
use Siren\WordPress\Extensions\WooCommerce\Services\RefundTransformerService;

/**
 * Reads the refunds a WooCommerce or Easy Digital Downloads order had before
 * Siren wrote refunds on transactions, and the order's lines.
 *
 * Each refund is read the way a live refund is: a WooCommerce refund with
 * the lines it names, through {@see RefundTransformerService}, an Easy
 * Digital Downloads 3 refund by its amount, as
 * {@see RefundTriggeredTransformer} reads one. Each keeps the date the store
 * made it. An order whose plugin is not active, or that is gone, has none.
 */
final class WordPressHistoricalOrderRefunds implements HistoricalOrderRefunds
{
    public const WOOCOMMERCE_ORDER = 'wc_order';
    public const EDD_ORDER = 'edd_order';

    /** More refunds than any order has. */
    private const MAX_REFUNDS = 500;

    public function __construct(
        private RefundTransformerService $woocommerce,
        private RefundTriggeredTransformer $edd
    ) {
    }

    /**
     * WooCommerce reads no order before it registered its order types, and
     * Easy Digital Downloads none before WordPress's `init`.
     */
    public function isReady(): bool
    {
        if (function_exists('wc_get_order') && !did_action('woocommerce_after_register_post_type')) {
            return false;
        }

        return !function_exists('edd_get_orders') || did_action('init') > 0;
    }

    /**
     * Only the plugins that are active, so a store that turns one on later
     * still has its sales gone through.
     */
    public function orderTypes(): array
    {
        $types = [];

        if (function_exists('wc_get_order')) {
            $types[] = self::WOOCOMMERCE_ORDER;
        }

        if (function_exists('edd_get_orders')) {
            $types[] = self::EDD_ORDER;
        }

        return $types;
    }

    public function historyFor(string $orderType, string $orderId): ?OrderRefundHistory
    {
        if (!ctype_digit($orderId) || (int) $orderId <= 0) {
            return null;
        }

        return match ($orderType) {
            self::WOOCOMMERCE_ORDER => $this->woocommerce((int) $orderId),
            self::EDD_ORDER => $this->edd((int) $orderId),
            default => null,
        };
    }

    private function woocommerce(int $orderId): ?OrderRefundHistory
    {
        if (!function_exists('wc_get_order')) {
            return null;
        }

        $order = wc_get_order($orderId);

        if (!$order instanceof \WC_Order) {
            return null;
        }

        $refunds = [];

        // WooCommerce lists an order's refunds newest first.
        foreach (array_reverse(method_exists($order, 'get_refunds') ? (array) $order->get_refunds() : []) as $refund) {
            if (!is_object($refund) || !method_exists($refund, 'get_id') || (int) $refund->get_id() <= 0) {
                continue;
            }

            $refunds[] = new EarlierRefund(
                $this->woocommerce->refundDetailsOf($refund, $order),
                self::date(method_exists($refund, 'get_date_created') ? $refund->get_date_created() : null)
            );
        }

        return new OrderRefundHistory($refunds, $this->woocommerceLines($order));
    }

    /**
     * The order's lines, by the ids its refunds name them by. Shipping is
     * one sale line under the id of the order's first shipping item, as
     * {@see OrderToTransactionDetailsAdapter} records it.
     *
     * @return list<OrderLineReference>
     */
    private function woocommerceLines(\WC_Order $order): array
    {
        $lines = [];

        foreach ($order->get_items('line_item') as $item) {
            if ((int) $item->get_id() <= 0) {
                continue;
            }

            $product = $item->get_product();
            $sku = $product instanceof \WC_Product ? (string) $product->get_sku() : '';
            $productId = (int) $item->get_product_id();

            if ($productId <= 0 && $product instanceof \WC_Product) {
                $productId = (int) $product->get_id();
            }

            $lines[] = new OrderLineReference(
                (string) (int) $item->get_id(),
                OrderLineReference::PRODUCT,
                (string) $item->get_name(),
                $sku !== '' ? $sku : null,
                $productId > 0 ? (string) $productId : null
            );
        }

        foreach ($order->get_fees() as $fee) {
            if ((int) $fee->get_id() > 0) {
                $lines[] = new OrderLineReference((string) (int) $fee->get_id(), OrderLineReference::FEE, (string) $fee->get_name());
            }
        }

        $shipping = OrderToTransactionDetailsAdapter::shippingLineId($order);

        if ($shipping !== null) {
            $lines[] = new OrderLineReference($shipping, OrderLineReference::SHIPPING, 'Shipping');
        }

        return $lines;
    }

    /**
     * An Easy Digital Downloads 3 order's refunds, each its own order. Before
     * EDD 3 a refund was a status, with nothing to read but the status.
     */
    private function edd(int $orderId): ?OrderRefundHistory
    {
        if (!function_exists('edd_get_orders')) {
            return null;
        }

        $rows = edd_get_orders([
            'parent' => $orderId,
            'type' => 'refund',
            'number' => self::MAX_REFUNDS,
            'orderby' => 'id',
            'order' => 'ASC',
        ]);
        $refunds = [];

        foreach (is_array($rows) ? $rows : [] as $refund) {
            $id = is_object($refund) ? ($refund->id ?? null) : null;

            if (!is_numeric($id) || (int) $id <= 0 || !isset($refund->total)) {
                continue;
            }

            $refunds[] = new EarlierRefund(
                new RefundDetails((string) (int) $id, $this->edd->amountOf($refund), [], false, RefundTriggeredTransformer::SOURCE),
                // EDD 3 keeps its dates in UTC.
                self::date(isset($refund->date_created) && is_string($refund->date_created) ? $refund->date_created : null, 'UTC')
            );
        }

        return new OrderRefundHistory($refunds);
    }

    private static function date(mixed $value, string $zone = 'UTC'): ?DateTimeImmutable
    {
        if ($value instanceof DateTimeInterface) {
            return DateTimeImmutable::createFromInterface($value);
        }

        if (!is_string($value) || trim($value) === '' || str_starts_with($value, '0000-00-00')) {
            return null;
        }

        try {
            return new DateTimeImmutable($value, new DateTimeZone($zone));
        } catch (\Exception $e) {
            return null;
        }
    }
}
