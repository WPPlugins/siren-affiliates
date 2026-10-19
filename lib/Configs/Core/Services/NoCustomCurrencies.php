<?php

namespace Siren\Configs\Core\Services;

use Siren\Configs\Core\Interfaces\CustomCurrencyLookup;

/**
 * No currencies of the org's own, as on an edition without custom currencies.
 */
final class NoCustomCurrencies implements CustomCurrencyLookup
{
    public function supported(): bool
    {
        return false;
    }

    public function find(string $code): ?\Siren\Commerce\Models\Currency
    {
        return null;
    }

    public function all(): array
    {
        return [];
    }
}
