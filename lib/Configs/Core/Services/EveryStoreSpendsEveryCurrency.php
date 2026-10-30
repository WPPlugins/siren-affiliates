<?php

namespace Siren\Configs\Core\Services;

use Siren\Configs\Core\Interfaces\CurrencyStoreBindings;

/**
 * The answer on a platform that runs one store, such as a WordPress site:
 * currencies are bound to no store, every currency spends everywhere, and
 * binding one does nothing.
 */
final class EveryStoreSpendsEveryCurrency implements CurrencyStoreBindings
{
    public function isEnforced(): bool
    {
        return false;
    }

    public function currentStoreId(): ?int
    {
        return null;
    }

    public function isSpendableAt(string $currency, ?int $storeId): bool
    {
        return true;
    }

    public function mayCheckOutAt(string $currency, ?int $storeId): bool
    {
        return true;
    }

    public function mayCheckOutAtCurrentStore(string $currency): bool
    {
        return true;
    }

    public function isSpendableAtCurrentStore(string $currency): bool
    {
        return true;
    }

    public function storesOf(string $currency): array
    {
        return [];
    }

    public function describeStoresOf(string $currency): array
    {
        return [];
    }

    public function foreignStores(array $storeIds): array
    {
        return [];
    }

    public function bind(string $currency, array $storeIds): void
    {
    }

    public function addStore(string $currency, int $storeId): void
    {
    }

    public function bindToEveryStoreWhenUnbound(string $currency): void
    {
    }

    public function release(string $currency): void
    {
    }
}
