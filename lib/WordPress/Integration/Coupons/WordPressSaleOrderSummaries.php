<?php

namespace Siren\WordPress\Integration\Coupons;

use DateTimeImmutable;
use DateTimeZone;
use Siren\Commerce\Adapters\FloatToIntPriceAdapter;
use Siren\Commerce\Interfaces\CurrencyProviderService;
use Siren\Coupons\Core\Interfaces\SaleOrderSummaries;
use Siren\Coupons\Core\Models\SaleOrderSummary;
use WC_Order;

/**
 * Reads orders from WooCommerce and Easy Digital Downloads. A plugin that is
 * not active answers nothing, the same as an order that's gone.
 */
class WordPressSaleOrderSummaries implements SaleOrderSummaries
{
    protected const PAGE_SIZE = 500;

    public function __construct(
        protected FloatToIntPriceAdapter $prices,
        protected ?CurrencyProviderService $currencies = null
    ) {
    }

    public function summaryForOrder(string $orderType, string $orderId): ?SaleOrderSummary
    {
        if (!ctype_digit($orderId) || (int) $orderId <= 0) {
            return null;
        }

        return match ($orderType) {
            WordPressSaleCouponCodes::WOOCOMMERCE_ORDER => $this->wooSummary((int) $orderId),
            WordPressSaleCouponCodes::EDD_ORDER => $this->eddSummary((int) $orderId),
            default => null,
        };
    }

    public function ordersUsingCode(string $orderType, string $code): ?array
    {
        return match ($orderType) {
            WordPressSaleCouponCodes::WOOCOMMERCE_ORDER => $this->wooOrdersUsing($code),
            WordPressSaleCouponCodes::EDD_ORDER => $this->eddOrdersUsing($code),
            default => null,
        };
    }

    protected function wooSummary(int $orderId): ?SaleOrderSummary
    {
        $order = function_exists('wc_get_order') ? wc_get_order($orderId) : null;

        if (!$order instanceof WC_Order) {
            return null;
        }

        $currency = (string) $order->get_currency();
        $created = $order->get_date_created();

        return new SaleOrderSummary(
            $this->minorUnits((float) $order->get_total(), $currency),
            $this->minorUnits((float) $order->get_subtotal(), $currency),
            $this->minorUnits((float) $order->get_discount_total(), $currency),
            array_values(array_map(static fn($item): string => trim((string) $item->get_name()), $order->get_items())),
            $created === null ? null : $created->getTimestamp()
        );
    }

    protected function eddSummary(int $orderId): ?SaleOrderSummary
    {
        $order = function_exists('edd_get_order') ? edd_get_order($orderId) : null;

        if (!is_object($order) || !is_numeric($order->total ?? null) || !function_exists('edd_get_order_items')) {
            return null;
        }

        $currency = (string) ($order->currency ?? '');
        $items = (array) edd_get_order_items(['order_id' => $orderId, 'number' => self::PAGE_SIZE]);

        return new SaleOrderSummary(
            $this->minorUnits((float) $order->total, $currency),
            $this->minorUnits((float) ($order->subtotal ?? 0), $currency),
            $this->minorUnits((float) ($order->discount ?? 0), $currency),
            array_map(static fn($item): string => trim((string) ($item->product_name ?? '')), array_values($items)),
            $this->eddCreatedAt($order->date_created ?? null)
        );
    }

    /**
     * Easy Digital Downloads keeps its dates in UTC.
     */
    protected function eddCreatedAt(mixed $date): ?int
    {
        if (!is_string($date) || $date === '') {
            return null;
        }

        try {
            return (new DateTimeImmutable($date, new DateTimeZone('UTC')))->getTimestamp();
        } catch (\Exception $e) {
            return null;
        }
    }

    /**
     * Coupon lines sit in this table whichever way the store keeps its orders.
     *
     * @return list<string>|null
     */
    protected function wooOrdersUsing(string $code): ?array
    {
        /** @phpstan-ignore phpnomad.general.globalKeyword */
        global $wpdb;

        if (!function_exists('wc_get_order')) {
            return null;
        }

        $ids = $wpdb->get_col($wpdb->prepare(
            "SELECT DISTINCT order_id FROM {$wpdb->prefix}woocommerce_order_items WHERE order_item_type = 'coupon' AND LOWER(order_item_name) = LOWER(%s)",
            $code
        ));

        return $wpdb->last_error !== '' ? null : array_values(array_map('strval', (array) $ids));
    }

    /**
     * Reads every page, and checks each code here since a plugin version may
     * not filter on it.
     *
     * @return list<string>|null
     */
    protected function eddOrdersUsing(string $code): ?array
    {
        if (!function_exists('edd_get_order_adjustments')) {
            return null;
        }

        $ids = [];
        $offset = 0;

        do {
            $page = (array) edd_get_order_adjustments([
                'object_type' => 'order',
                'type' => 'discount',
                'description' => $code,
                'number' => self::PAGE_SIZE,
                'offset' => $offset,
            ]);

            foreach ($page as $adjustment) {
                $orderId = is_object($adjustment) ? (string) ($adjustment->object_id ?? '') : '';

                if ($orderId !== '' && mb_strtolower(trim((string) ($adjustment->description ?? ''))) === mb_strtolower(trim($code))) {
                    $ids[$orderId] = $orderId;
                }
            }

            $offset += count($page);
        } while (count($page) >= self::PAGE_SIZE);

        return array_map('strval', array_keys($ids));
    }

    protected function minorUnits(float $amount, string $currency): int
    {
        return $this->prices->toInt($amount, $this->currencies?->resolveCurrency($currency));
    }
}
