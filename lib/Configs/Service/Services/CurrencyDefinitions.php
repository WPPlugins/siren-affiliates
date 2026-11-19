<?php

namespace Siren\Configs\Service\Services;

use Siren\Commerce\Interfaces\CurrencyProviderService;
use Siren\Commerce\Models\Currency;

/**
 * The current org's currency definitions, in the shape
 * `GET /registries/currencies` answers with. One builder for that route and
 * for the "My organizations" table, so a currency formats the same in both.
 *
 * Runs in the current tenant.
 */
class CurrencyDefinitions
{
    public function __construct(protected CurrencyProviderService $currencies)
    {
    }

    /**
     * @return list<array{code: string, label: string, name: string, symbol: string, symbolPosition: string, scale: int, decimalPlaces: int, type: string, isDefault: bool}>
     *         Every currency the org defines, in the provider's order. `isDefault` is true for the org's default only.
     */
    public function all(): array
    {
        $default = $this->currencies->getDefaultCurrency();
        $defaultCode = $default ? $default->getId() : null;

        return array_values(array_map(fn(Currency $currency) => [
            'code' => $currency->getId(),
            'label' => $currency->getId(),
            'name' => $currency->getName(),
            'symbol' => $currency->getSymbol(),
            'symbolPosition' => $currency->getPosition(),
            'scale' => $currency->getScale(),
            'decimalPlaces' => $currency->getDecimalPlaces(),
            'type' => $currency->getType(),
            'isDefault' => $currency->getId() === $defaultCode,
        ], $this->currencies->getCurrencies()));
    }
}
