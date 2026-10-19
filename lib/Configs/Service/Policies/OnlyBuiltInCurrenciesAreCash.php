<?php

namespace Siren\Configs\Service\Policies;

use Siren\Commerce\Interfaces\CurrencyProviderService;
use Siren\Configs\Core\Interfaces\StoreCreditCurrencies;
use Siren\Core\Service\Validations\IsUppercaseCode;

/**
 * An edition without custom currencies or store credit: the built-in
 * currencies are cash, and any other code counts as store credit, so
 * nothing unknown is ever treated as cash. A code that isn't upper-case
 * letters, digits and underscores counts as store credit, because MySQL
 * compares "USD " and "usd" equal to "USD". The Essentials initializer
 * binds the org's own answer over this.
 */
final class OnlyBuiltInCurrenciesAreCash implements StoreCreditCurrencies
{
    public function __construct(protected CurrencyProviderService $currencies)
    {
    }

    public function isStoreCredit(string $currency): bool
    {
        return !IsUppercaseCode::matches($currency) || $this->currencies->getCurrencyFromCode($currency) === null;
    }
}
