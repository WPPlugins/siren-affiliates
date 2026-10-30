<?php

namespace Siren\WordPress\Extensions\EDD\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Commerce\Models\Currency;
use Siren\Configs\Core\Events\CurrencyRegistryInitiated;

/**
 * Registers the Easy Digital Downloads store currency with the store's own settings.
 *
 * EDD knows the currency's symbol, where the store places it, and whether the
 * currency shows decimals. Those become the currency's definition, so Siren
 * draws an amount the way the storefront does.
 *
 * The scale stays at hundredths, because the order adapter writes every
 * amount through {@see \Siren\Commerce\Adapters\FloatToIntPriceAdapter} in
 * hundredths.
 *
 * This runs after the core listener, because integrations load after core,
 * so the store's definition replaces the built-in one for the same code.
 *
 * @see CurrencyRegistryInitiated
 * @see docs/architecture/currency-formatting.md
 *
 * @implements CanHandle<CurrencyRegistryInitiated>
 */
class RegisterEddStoreCurrency implements CanHandle
{
    /**
     * @inheritDoc
     */
    public function handle(Event $event): void
    {
        if (!function_exists('edd_get_currency')) {
            return;
        }

        $code = strtoupper((string) edd_get_currency());

        if ($code === '') {
            return;
        }

        $event->addCurrency($code, fn() => new Currency(
            $code,
            $this->getSymbol($code),
            $this->getPosition(),
            $this->getName($code),
            Currency::DEFAULT_SCALE,
            $this->getDecimalPlaces($code)
        ));
    }

    /**
     * EDD returns the symbol as an HTML entity, such as "&#36;".
     */
    protected function getSymbol(string $code): string
    {
        if (!function_exists('edd_currency_symbol')) {
            return $code;
        }

        $symbol = html_entity_decode((string) edd_currency_symbol($code), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim($symbol) === '' ? $code : $symbol;
    }

    protected function getPosition(): string
    {
        if (!function_exists('edd_get_option')) {
            return 'before';
        }

        return edd_get_option('currency_position', 'before') === 'after' ? 'after' : 'before';
    }

    protected function getName(string $code): ?string
    {
        if (!function_exists('edd_get_currencies')) {
            return null;
        }

        $names = edd_get_currencies();
        $name = is_array($names) ? ($names[$code] ?? null) : null;

        return is_string($name) ? html_entity_decode($name, ENT_QUOTES | ENT_HTML5, 'UTF-8') : null;
    }

    /**
     * EDD shows two decimals, or none for currencies it lists as zero-decimal.
     */
    protected function getDecimalPlaces(string $code): int
    {
        if (!function_exists('edd_currency_decimal_filter')) {
            return Currency::DEFAULT_SCALE;
        }

        return max(0, min(Currency::DEFAULT_SCALE, (int) edd_currency_decimal_filter(Currency::DEFAULT_SCALE, $code)));
    }
}
