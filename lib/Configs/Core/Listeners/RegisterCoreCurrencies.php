<?php

namespace Siren\Configs\Core\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Commerce\Models\Currency;
use Siren\Configs\Core\Events\CurrencyRegistryInitiated;

/**
 * Registers the real currencies Siren knows, each with its own definition.
 *
 * Every one is stored in hundredths (scale 2), because every writer in Siren
 * has always multiplied real money by 100. JPY and KRW have no minor unit in
 * daily use, so they show no decimal places.
 *
 * @see docs/architecture/currency-formatting.md
 */
class RegisterCoreCurrencies implements CanHandle
{
    /**
     * @inheritDoc
     */
    public function handle(Event $event): void
    {
        $event->addCurrency('USD', fn() => new Currency('USD', '$', 'before', 'US Dollar'));
        $event->addCurrency('EUR', fn() => new Currency('EUR', '€', 'before', 'Euro'));
        $event->addCurrency('GBP', fn() => new Currency('GBP', '£', 'before', 'British Pound'));
        $event->addCurrency('JPY', fn() => new Currency('JPY', '¥', 'before', 'Japanese Yen', Currency::DEFAULT_SCALE, 0));
        $event->addCurrency('RUB', fn() => new Currency('RUB', '₽', 'before', 'Russian Ruble'));
        $event->addCurrency('CNY', fn() => new Currency('CNY', '¥', 'before', 'Chinese Yuan'));
        $event->addCurrency('AUD', fn() => new Currency('AUD', '$', 'before', 'Australian Dollar'));
        $event->addCurrency('CAD', fn() => new Currency('CAD', '$', 'before', 'Canadian Dollar'));
        $event->addCurrency('INR', fn() => new Currency('INR', '₹', 'before', 'Indian Rupee'));
        $event->addCurrency('BRL', fn() => new Currency('BRL', 'R$', 'before', 'Brazilian Real'));
        $event->addCurrency('ZAR', fn() => new Currency('ZAR', 'R', 'before', 'South African Rand'));
        $event->addCurrency('SGD', fn() => new Currency('SGD', '$', 'before', 'Singapore Dollar'));
        $event->addCurrency('MYR', fn() => new Currency('MYR', 'RM', 'before', 'Malaysian Ringgit'));
        $event->addCurrency('THB', fn() => new Currency('THB', '฿', 'before', 'Thai Baht'));
        $event->addCurrency('SEK', fn() => new Currency('SEK', 'kr', 'before', 'Swedish Krona'));
        $event->addCurrency('CHF', fn() => new Currency('CHF', 'CHF', 'before', 'Swiss Franc'));
        $event->addCurrency('NZD', fn() => new Currency('NZD', '$', 'before', 'New Zealand Dollar'));
        $event->addCurrency('MXN', fn() => new Currency('MXN', '$', 'before', 'Mexican Peso'));
        $event->addCurrency('HKD', fn() => new Currency('HKD', '$', 'before', 'Hong Kong Dollar'));
        $event->addCurrency('NOK', fn() => new Currency('NOK', 'kr', 'before', 'Norwegian Krone'));
        $event->addCurrency('KRW', fn() => new Currency('KRW', '₩', 'before', 'South Korean Won', Currency::DEFAULT_SCALE, 0));
        $event->addCurrency('TRY', fn() => new Currency('TRY', '₺', 'before', 'Turkish Lira'));
        $event->addCurrency('PLN', fn() => new Currency('PLN', 'zł', 'before', 'Polish Zloty'));
    }
}