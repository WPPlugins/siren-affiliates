<?php

namespace Siren\WordPress\Integration\Customers;

use Siren\Commerce\Models\CustomerFact;
use Siren\Customers\Core\Interfaces\SaleCustomerFacts;
use Siren\WordPress\Extensions\EDD\Transformers\CustomerIdentifiedTransformer;
use Siren\WordPress\Extensions\WooCommerce\Services\CustomerTransformerService;
use WC_Order;

/**
 * Reads the customer of an older sale from the store plugin's own order, the
 * same way a checkout names its customer: a WooCommerce order through
 * {@see CustomerTransformerService}, an Easy Digital Downloads payment through
 * {@see CustomerIdentifiedTransformer}. An order whose plugin is not active,
 * or that is gone, names no one.
 */
class WordPressSaleCustomerFacts implements SaleCustomerFacts
{
    public const WOOCOMMERCE_ORDER = 'wc_order';
    public const EDD_ORDER = 'edd_order';

    public function __construct(
        protected CustomerTransformerService $woocommerce,
        protected CustomerIdentifiedTransformer $edd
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

        return !function_exists('edd_get_payment') || did_action('init') > 0;
    }

    public function orderTypes(): array
    {
        return [self::WOOCOMMERCE_ORDER, self::EDD_ORDER];
    }

    public function factFor(string $orderType, string $orderId): ?CustomerFact
    {
        if (!$this->isReady()) {
            return null;
        }

        if (!ctype_digit($orderId) || (int) $orderId <= 0) {
            return null;
        }

        if ($orderType === self::WOOCOMMERCE_ORDER && function_exists('wc_get_order')) {
            $order = wc_get_order((int) $orderId);

            return $order instanceof WC_Order ? $this->woocommerce->factFor($order, null) : null;
        }

        if ($orderType === self::EDD_ORDER && function_exists('edd_get_payment')) {
            $payment = edd_get_payment((int) $orderId);

            return is_object($payment) ? $this->edd->factFor($payment, null) : null;
        }

        return null;
    }
}
