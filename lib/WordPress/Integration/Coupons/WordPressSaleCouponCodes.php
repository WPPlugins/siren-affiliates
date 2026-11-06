<?php

namespace Siren\WordPress\Integration\Coupons;

use Siren\Coupons\Core\Interfaces\SaleCouponCodes;
use Siren\Coupons\Core\Models\Coupon;
use Siren\WordPress\Extensions\EDD\Transformers\SaleTriggeredTransformer;
use WC_Order;

/**
 * Reads the coupon codes of an older sale from the store plugin's own order:
 * a WooCommerce order's coupon lines, and an Easy Digital Downloads order's
 * discount adjustments. An order whose plugin is not active, or that is
 * gone, names no code, and neither does a renewal order, since Siren links
 * coupon uses to sales only. The connector reads orders through this too,
 * so moved stores skip renewals the same way.
 *
 * Each code comes once, whatever its case, and an empty code or one longer
 * than a coupon code can be is left out.
 */
class WordPressSaleCouponCodes implements SaleCouponCodes
{
    public const WOOCOMMERCE_ORDER = 'wc_order';
    public const EDD_ORDER = 'edd_order';

    /** The meta WooCommerce Subscriptions writes on a renewal order. */
    public const WOOCOMMERCE_RENEWAL_META = '_subscription_renewal';

    /**
     * WooCommerce reads no order before it registered its order types, and
     * Easy Digital Downloads none before WordPress's `init`.
     */
    public function isReady(): bool
    {
        if (function_exists('wc_get_order') && !did_action('woocommerce_after_register_post_type')) {
            return false;
        }

        return !function_exists('edd_get_order_adjustments') || did_action('init') > 0;
    }

    public function orderTypes(): array
    {
        return [self::WOOCOMMERCE_ORDER, self::EDD_ORDER];
    }

    public function codesForOrder(string $orderType, string $orderId): array
    {
        if (!$this->isReady() || !ctype_digit($orderId) || (int) $orderId <= 0) {
            return [];
        }

        $codes = match ($orderType) {
            self::WOOCOMMERCE_ORDER => $this->wooCodes((int) $orderId),
            self::EDD_ORDER => $this->eddCodes((int) $orderId),
            default => [],
        };

        $clean = [];

        foreach ($codes as $code) {
            if (!is_string($code)) {
                continue;
            }

            $code = trim($code);

            if ($code !== '' && mb_strlen($code) <= Coupon::CODE_LENGTH) {
                $clean[mb_strtolower($code)] ??= $code;
            }
        }

        return array_values($clean);
    }

    /**
     * @return array<int, mixed>
     */
    protected function wooCodes(int $orderId): array
    {
        if (!function_exists('wc_get_order')) {
            return [];
        }

        $order = wc_get_order($orderId);

        if (!$order instanceof WC_Order || $this->isWooRenewal($order)) {
            return [];
        }

        return (array) $order->get_coupon_codes();
    }

    /**
     * Whether the order renews a WooCommerce Subscriptions subscription:
     * through Subscriptions when it is active, or by the meta it writes on
     * every renewal order when it is not, as on a store that removed it.
     */
    protected function isWooRenewal(WC_Order $order): bool
    {
        if (function_exists('wcs_order_contains_renewal')) {
            return (bool) wcs_order_contains_renewal($order);
        }

        return !empty($order->get_meta(self::WOOCOMMERCE_RENEWAL_META));
    }

    /**
     * @return array<int, mixed>
     */
    protected function eddCodes(int $orderId): array
    {
        if (!function_exists('edd_get_order_adjustments') || $this->isEddRenewal($orderId)) {
            return [];
        }

        $adjustments = edd_get_order_adjustments([
            'object_id' => $orderId,
            'object_type' => 'order',
            'type' => 'discount',
        ]);

        return array_map(static fn($adjustment) => is_object($adjustment) ? ($adjustment->description ?? null) : null, (array) $adjustments);
    }

    /**
     * Whether the payment is a renewal Easy Digital Downloads Recurring
     * recorded, which it does with the status the EDD integration reads
     * ({@see SaleTriggeredTransformer::RENEWAL_STATUS}).
     */
    protected function isEddRenewal(int $orderId): bool
    {
        $payment = function_exists('edd_get_payment') ? edd_get_payment($orderId) : null;

        return is_object($payment) && ($payment->status ?? null) === SaleTriggeredTransformer::RENEWAL_STATUS;
    }
}
