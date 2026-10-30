<?php

namespace Siren\Properties\Service\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DuplicateEntryException;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Configs\Core\Interfaces\CurrencyStoreBindings;
use Siren\Properties\Core\Datastores\CustomCurrencyProperty\Interfaces\CustomCurrencyPropertyDatastore;
use Siren\Properties\Core\Datastores\Property\Interfaces\PropertyDatastore;
use Siren\Properties\Core\Events\CurrencyBoundToProperty;
use Siren\Properties\Core\Events\CurrencyUnboundFromProperty;
use Siren\Properties\Core\Interfaces\PropertyContextProvider;
use Siren\Properties\Core\Models\CustomCurrencyProperty;
use Siren\Properties\Core\Models\Property;

/**
 * Siren Cloud's answer: a custom currency is bound to the stores, the
 * Properties, named in its bindings, and store credit in it spends only from
 * those.
 *
 * A currency with no bindings spends nowhere. Creating a currency needs a
 * store, so an unbound one only exists when a path skipped the binding, and
 * it is safer for it to spend at no store than at every store. A lookup that
 * fails counts as not spendable, so nothing is spent on a guess.
 *
 * Every read and write runs through the tenant-scoped datastores, so each
 * binding and each store is the current org's.
 *
 * Each store a currency gains or loses is announced after the row is
 * written ({@see CurrencyBoundToProperty}, {@see CurrencyUnboundFromProperty}),
 * so it shows in that Property's activity.
 */
class StoredCurrencyStoreBindings implements CurrencyStoreBindings
{
    public function __construct(
        protected CustomCurrencyPropertyDatastore $bindings,
        protected PropertyDatastore $properties,
        protected PropertyContextProvider $context,
        protected ?EventStrategy $events = null,
    ) {
    }

    public function isEnforced(): bool
    {
        return true;
    }

    public function currentStoreId(): ?int
    {
        return $this->context->getWritePropertyId();
    }

    public function isSpendableAt(string $currency, ?int $storeId): bool
    {
        if ($storeId === null) {
            return true;
        }

        try {
            return $this->bindings->countAndWhere([
                ['column' => 'currencyCode', 'operator' => '=', 'value' => $currency],
                ['column' => 'propertyId', 'operator' => '=', 'value' => $storeId],
            ]) > 0;
        } catch (\Throwable $e) {
            return false;
        }
    }

    public function mayCheckOutAt(string $currency, ?int $storeId): bool
    {
        // A checkout with no store is not a bound store's checkout.
        return $storeId !== null && $this->isSpendableAt($currency, $storeId);
    }

    public function mayCheckOutAtCurrentStore(string $currency): bool
    {
        return $this->mayCheckOutAt($currency, $this->currentStoreId());
    }

    public function isSpendableAtCurrentStore(string $currency): bool
    {
        return $this->isSpendableAt($currency, $this->currentStoreId());
    }

    public function storesOf(string $currency): array
    {
        $ids = array_map(
            static fn(CustomCurrencyProperty $row): int => $row->getPropertyId(),
            $this->rowsOf($currency)
        );
        sort($ids);

        return array_values(array_unique($ids));
    }

    public function describeStoresOf(string $currency): array
    {
        $ids = $this->storesOf($currency);

        if ($ids === []) {
            return [];
        }

        $names = [];
        foreach ($this->storesAmong($ids) as $store) {
            $names[$store->getId()] = $store->getName();
        }

        $described = [];
        foreach ($ids as $id) {
            $described[] = ['id' => $id, 'name' => $names[$id] ?? ''];
        }

        return $described;
    }

    public function foreignStores(array $storeIds): array
    {
        $wanted = array_values(array_unique(array_map('intval', $storeIds)));

        if ($wanted === []) {
            return [];
        }

        $found = array_map(static fn(Property $store): int => $store->getId(), $this->storesAmong($wanted));

        return array_values(array_diff($wanted, $found));
    }

    public function bind(string $currency, array $storeIds): void
    {
        $desired = array_values(array_unique(array_map('intval', $storeIds)));

        if ($desired === []) {
            throw new \InvalidArgumentException('A currency must be bound to at least one store.');
        }

        if ($this->foreignStores($desired) !== []) {
            throw new \InvalidArgumentException('A currency can only be bound to stores of your organization.');
        }

        $existing = [];
        foreach ($this->rowsOf($currency) as $row) {
            $existing[$row->getPropertyId()] = $row->getId();
        }

        // Add before removing, so the currency is never left unbound while it
        // changes.
        foreach ($desired as $storeId) {
            if (!array_key_exists($storeId, $existing)) {
                $this->insert($currency, $storeId);
            }
        }

        foreach ($existing as $storeId => $rowId) {
            if (!in_array($storeId, $desired, true)) {
                $this->bindings->delete($rowId);
                $this->events?->broadcast(new CurrencyUnboundFromProperty($currency, $storeId));
            }
        }
    }

    public function addStore(string $currency, int $storeId): void
    {
        if ($this->foreignStores([$storeId]) !== []) {
            throw new \InvalidArgumentException('A currency can only be bound to stores of your organization.');
        }

        $this->insert($currency, $storeId);
    }

    public function bindToEveryStoreWhenUnbound(string $currency): void
    {
        if ($this->rowsOf($currency) !== []) {
            return;
        }

        /** @var Property[] $stores */
        $stores = $this->properties->andWhere([]);

        foreach ($stores as $store) {
            $this->insert($currency, $store->getId());
        }
    }

    public function release(string $currency): void
    {
        foreach ($this->rowsOf($currency) as $row) {
            $this->bindings->delete($row->getId());
            $this->events?->broadcast(new CurrencyUnboundFromProperty($currency, $row->getPropertyId()));
        }
    }

    /**
     * @return CustomCurrencyProperty[]
     * @throws DatastoreErrorException
     */
    protected function rowsOf(string $currency): array
    {
        $rows = $this->bindings->andWhere([
            ['column' => 'currencyCode', 'operator' => '=', 'value' => $currency],
        ]);

        return array_values(array_filter($rows, static fn($row): bool => $row instanceof CustomCurrencyProperty));
    }

    /**
     * @param int[] $ids
     * @return Property[]
     * @throws DatastoreErrorException
     */
    protected function storesAmong(array $ids): array
    {
        $stores = $this->properties->andWhere([
            ['column' => 'id', 'operator' => 'IN', 'value' => $ids],
        ]);

        return array_values(array_filter($stores, static fn($store): bool => $store instanceof Property));
    }

    /**
     * @throws DatastoreErrorException
     */
    protected function insert(string $currency, int $storeId): void
    {
        try {
            $this->bindings->create(['currencyCode' => $currency, 'propertyId' => $storeId]);
        } catch (DuplicateEntryException $e) {
            // Already bound.
            return;
        } catch (DatastoreErrorException $e) {
            // A second request bound it between the check and the write.
            if (stripos($e->getMessage(), 'duplicate') === false) {
                throw $e;
            }

            return;
        }

        $this->events?->broadcast(new CurrencyBoundToProperty($currency, $storeId));
    }
}
