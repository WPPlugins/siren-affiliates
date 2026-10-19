<?php

namespace Siren\WordPress\Integration\Strategies;

use Siren\Configs\Core\Interfaces\PlatformDefaultCurrency;

/**
 * WooCommerce's store currency, when WooCommerce is active.
 */
class WooCommerceDefaultCurrency implements PlatformDefaultCurrency
{
    public function getCurrencyCode(): ?string
    {
        if (!function_exists('get_woocommerce_currency')) {
            return null;
        }

        $code = get_woocommerce_currency();

        return is_string($code) && $code !== '' ? $code : null;
    }
}
