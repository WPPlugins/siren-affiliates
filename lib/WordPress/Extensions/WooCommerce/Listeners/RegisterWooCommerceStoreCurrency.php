<?php

namespace Siren\WordPress\Extensions\WooCommerce\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Commerce\Models\Currency;
use Siren\Configs\Core\Events\CurrencyRegistryInitiated;

/**
 * Registers the WooCommerce store currency with the store's own settings.
 *
 * WooCommerce knows the currency's symbol, where the store places it, and how
 * many decimals the store shows. Those become the currency's definition, so
 * Siren draws an amount the way the storefront does. A store currency core
 * does not list (DKK, say) becomes a registered currency here.
 *
 * The scale stays at hundredths, because the order adapter writes every
 * amount through {@see \Siren\Commerce\Adapters\FloatToIntPriceAdapter} in
 * hundredths. The store's decimals setting only changes what is shown.
 *
 * This runs after the core listener, because integrations load after core,
 * so the store's definition replaces the built-in one for the same code.
 *
 * @see CurrencyRegistryInitiated
 * @see docs/architecture/currency-formatting.md
 *
 * @implements CanHandle<CurrencyRegistryInitiated>
 */
class RegisterWooCommerceStoreCurrency implements CanHandle
{
    /**
     * @inheritDoc
     */
    public function handle(Event $event): void
    {
        if (!function_exists('get_woocommerce_currency')) {
            return;
        }

        $code = strtoupper((string) get_woocommerce_currency());

        if ($code === '') {
            return;
        }

        $event->addCurrency($code, fn() => new Currency(
            $code,
            $this->getSymbol($code),
            $this->getPosition(),
            $this->getName($code),
            Currency::DEFAULT_SCALE,
            $this->getDecimalPlaces()
        ));
    }

    /**
     * WooCommerce returns the symbol as an HTML entity, such as "&#36;".
     */
    protected function getSymbol(string $code): string
    {
        if (!function_exists('get_woocommerce_currency_symbol')) {
            return $code;
        }

        $symbol = html_entity_decode((string) get_woocommerce_currency_symbol($code), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim($symbol) === '' ? $code : $symbol;
    }

    /**
     * WooCommerce has four positions: left, right, and each with a space.
     */
    protected function getPosition(): string
    {
        $position = (string) get_option('woocommerce_currency_pos', 'left');

        return str_starts_with($position, 'right') ? 'after' : 'before';
    }

    protected function getName(string $code): ?string
    {
        if (!function_exists('get_woocommerce_currencies')) {
            return null;
        }

        $names = get_woocommerce_currencies();
        $name = is_array($names) ? ($names[$code] ?? null) : null;

        return is_string($name) ? html_entity_decode($name, ENT_QUOTES | ENT_HTML5, 'UTF-8') : null;
    }

    /**
     * The store's "number of decimals" setting, kept within what is stored.
     */
    protected function getDecimalPlaces(): int
    {
        if (!function_exists('wc_get_price_decimals')) {
            return Currency::DEFAULT_SCALE;
        }

        return max(0, min(Currency::DEFAULT_SCALE, (int) wc_get_price_decimals()));
    }
}
