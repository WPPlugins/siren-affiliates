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
     * Retrieves all registered currencies from the registry.
     *
     * @return Currency[] An array of all registered currency instances.
     */
    public function getCurrencies(): array;
}