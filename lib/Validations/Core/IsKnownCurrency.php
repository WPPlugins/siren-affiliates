<?php

namespace Siren\Validations\Core;

use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Validation;
use Siren\Commerce\Interfaces\CurrencyProviderService;

/**
 * Validates that a request parameter is a currency this organization has:
 * one of the built-in currencies or one of its own custom currencies.
 *
 * The code must match exactly, including case. Currency codes are stored and
 * compared in upper case everywhere else, so "usd" would write rows that no
 * screen looks up.
 */
class IsKnownCurrency implements Validation
{
    use AllowsNull;

    protected CurrencyProviderService $currencies;

    public function __construct(CurrencyProviderService $currencies)
    {
        $this->currencies = $currencies;
    }

    /** @inheritDoc */
    public function isValid(string $key, Request $request): bool
    {
        if ($this->isAllowedNull($key, $request)) {
            return true;
        }

        $value = $request->getParam($key);

        return is_string($value)
            && $value !== ''
            && in_array($value, array_map('strval', $this->currencies->getCurrencyIdentifiers()), true);
    }

    /** @inheritDoc */
    public function getErrorMessage(string $key, Request $request): string
    {
        return "$key must be a currency code this organization uses, such as USD or one of its custom currencies.";
    }

    /**
     * @return array<string, mixed>
     */
    public function getContext(): array
    {
        return [];
    }

    /** @inheritDoc */
    public function getType(): string
    {
        return 'UNKNOWN_CURRENCY';
    }
}
