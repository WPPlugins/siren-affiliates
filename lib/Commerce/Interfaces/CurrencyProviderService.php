<?php

namespace Siren\Commerce\Interfaces;

use Siren\Commerce\Models\Currency;

interface CurrencyProviderService
{
    /**
     * Gets the currency from the provided code.
     *
     * @param string $currencyCode
     * @return ?Currency
     * @throws
     */
    public function getCurrencyFromCode(string $currencyCode): ?Currency;

    /**
     * Gets the definition to read an amount with. Never null.
     *
     * A registered code returns its currency. An empty code, or the legacy
     * marker 'currency', returns the default currency. Any other code returns
     * a fallback that shows the code after the number and reads the amount in
     * hundredths, which is how every writer stored an unregistered code.
     *
     * @param string|null $currencyCode
     * @return Currency
     */
    public function resolveCurrency(?string $currencyCode): Currency;

    /**
     * Retrieves the default currency configured for the system.
     *
     * @return Currency|null The default currency instance, or null if not configured or not found.
     */
    public function getDefaultCurrency(): ?Currency;

    /**
     * @param Currency $currency
     * @return mixed
     */
    public function setCurrency(Currency $currency);

    /**
     * Retrieves all registered currency identifiers from the registry.
     *
     * @return string[] An array of all registered currency code identifiers.
     */
    public function getCurrencyIdentifiers(): array;

    /**
     * Retrieves the codes of the built-in currencies, leaving out any an
     * organization defined itself.
     *
     * @return string[]
     */
    public function getBuiltInCurrencyIdentifiers(): array;

    /**
     * Retrieves all registered currencies from the registry.
     *
     * @return Currency[] An array of all registered currency instances.
     */
    public function getCurrencies(): array;
}