<?php

namespace Siren\Validations\Core;

use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Validation;
use Siren\Commerce\Interfaces\CurrencyProviderService;

/**
 * Validates that a currency code does not match a built-in currency.
 *
 * Custom currencies are for store credit, so one may not take the code of a
 * currency that is money, such as USD. The comparison trims and upper-cases
 * the code first, because MySQL's collations treat "usd" and "USD " as equal
 * to "USD". A value that is not text is left to the other checks.
 */
class IsNotBuiltInCurrencyCode implements Validation
{
    public function __construct(protected CurrencyProviderService $currencies)
    {
    }

    /** @inheritDoc */
    public function isValid(string $key, Request $request): bool
    {
        $value = $request->getParam($key);

        if (!is_string($value)) {
            return true;
        }

        return !in_array(self::normalize($value), self::normalizeAll($this->currencies->getBuiltInCurrencyIdentifiers()), true);
    }

    /** @inheritDoc */
    public function getErrorMessage(string $key, Request $request): string
    {
        return self::normalize((string) $request->getParam($key))
            . ' is already a built-in currency. Choose a different code for your own currency.';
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
        return 'BUILT_IN_CURRENCY_CODE';
    }

    private static function normalize(string $code): string
    {
        return strtoupper(trim($code));
    }

    /**
     * @param array<mixed> $codes
     * @return string[]
     */
    private static function normalizeAll(array $codes): array
    {
        return array_map(fn($code) => self::normalize((string) $code), $codes);
    }
}
