<?php

namespace Siren\Configs\Core\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Commerce\Models\Currency;
use Siren\Configs\Core\Events\CurrencyRegistryInitiated;

class RegisterCoreCurrencies implements CanHandle
{
    /**
     * @inheritDoc
     */
    public function handle(Event $event): void
    {
        $event->addCurrency('USD', fn() => new Currency('USD', '$'));
        $event->addCurrency('EUR', fn() => new Currency('EUR', '€'));
        $event->addCurrency('GBP', fn() => new Currency('GBP', '£'));
        $event->addCurrency('JPY', fn() => new Currency('JPY', '¥'));
        $event->addCurrency('RUB', fn() => new Currency('RUB', '₽'));
        $event->addCurrency('CNY', fn() => new Currency('CNY', '¥'));
        $event->addCurrency('AUD', fn() => new Currency('AUD', '$'));
        $event->addCurrency('CAD', fn() => new Currency('CAD', '$'));
        $event->addCurrency('INR', fn() => new Currency('INR', '₹'));
        $event->addCurrency('BRL', fn() => new Currency('BRL', 'R$'));
        $event->addCurrency('ZAR', fn() => new Currency('ZAR', 'R'));
        $event->addCurrency('SGD', fn() => new Currency('SGD', '$'));
        $event->addCurrency('MYR', fn() => new Currency('MYR', 'RM'));
        $event->addCurrency('THB', fn() => new Currency('THB', '฿'));
        $event->addCurrency('SEK', fn() => new Currency('SEK', 'kr'));
        $event->addCurrency('CHF', fn() => new Currency('CHF', 'CHF'));
        $event->addCurrency('NZD', fn() => new Currency('NZD', '$'));
        $event->addCurrency('MXN', fn() => new Currency('MXN', '$'));
        $event->addCurrency('HKD', fn() => new Currency('HKD', '$'));
        $event->addCurrency('NOK', fn() => new Currency('NOK', 'kr'));
        $event->addCurrency('KRW', fn() => new Currency('KRW', '₩'));
        $event->addCurrency('TRY', fn() => new Currency('TRY', '₺'));
        $event->addCurrency('RUB', fn() => new Currency('RUB', '₽'));
        $event->addCurrency('PLN', fn() => new Currency('PLN', 'zł'));
    }
}