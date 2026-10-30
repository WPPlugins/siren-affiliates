<?php

namespace Siren\Configs\Core\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;

/**
 * Which stores a custom currency is bound to.
 *
 * On Siren Cloud a store is a Property, a connected site. Store credit in a
 * custom currency is scoped to the stores bound to that currency. It can be
 * held, redeemed and spent at a checkout only from one of them, and a store
 * sees a collaborator's balance only in the currencies bound to it.
 *
 * Every other platform runs one store, so there is nothing to bind. Its
 * answer is {@see \Siren\Configs\Core\Services\EveryStoreSpendsEveryCurrency}:
 * nothing is enforced, every currency spends everywhere, and the writes do
 * nothing. Siren Cloud binds the stored answer over it.
 *
 * Work no store started, such as a dashboard action, has no store and acts
 * for the whole org.
 */
interface CurrencyStoreBindings
{
    /**
     * Whether currencies are bound to stores here. When false, every other
     * method describes a platform where each currency spends everywhere.
     */
    public function isEnforced(): bool;

    /**
     * The store whose request is running, or null when no store started it.
     */
    public function currentStoreId(): ?int;

    /**
     * Whether credit in a currency may be held, redeemed or spent at a
     * checkout from this store. A null store is no store, and may. This is
     * the one check every place that holds or spends credit asks.
     */
    public function isSpendableAt(string $currency, ?int $storeId): bool;

    /**
     * Whether credit in a currency may be held, settled or redeemed at a
     * checkout, or offered as available there. Where currencies are bound to
     * stores, a checkout that names no store, such as one from an org-wide
     * API key, may not spend any credit. Where they are not, it always may.
     * Only read-only balance views for the admin and portal use the lenient
     * {@see isSpendableAt()}.
     */
    public function mayCheckOutAt(string $currency, ?int $storeId): bool;

    /**
     * {@see mayCheckOutAt()} for the store whose request is running.
     */
    public function mayCheckOutAtCurrentStore(string $currency): bool;

    /**
     * {@see isSpendableAt()} for the store whose request is running.
     */
    public function isSpendableAtCurrentStore(string $currency): bool;

    /**
     * The ids of the stores a currency is bound to, in id order.
     *
     * @return int[]
     * @throws DatastoreErrorException
     */
    public function storesOf(string $currency): array;

    /**
     * The stores a currency is bound to, by id and name, for a screen.
     *
     * @return array<int, array{id: int, name: string}>
     * @throws DatastoreErrorException
     */
    public function describeStoresOf(string $currency): array;

    /**
     * The ids among these that are not a store of the current org.
     *
     * @param int[] $storeIds
     * @return int[]
     * @throws DatastoreErrorException
     */
    public function foreignStores(array $storeIds): array;

    /**
     * Binds a currency to exactly these stores. The set may not be empty and
     * every id must be a store of the current org.
     *
     * @param int[] $storeIds
     * @throws \InvalidArgumentException When the set is empty or names a store the org does not have.
     * @throws DatastoreErrorException
     */
    public function bind(string $currency, array $storeIds): void;

    /**
     * Binds a currency to one more store. A store already bound stays so.
     *
     * @throws \InvalidArgumentException When the store is not one of the org.
     * @throws DatastoreErrorException
     */
    public function addStore(string $currency, int $storeId): void;

    /**
     * Binds a currency to every store the current org has, for a currency
     * made by a path that names no store, such as a recipe. A currency that
     * is already bound is left alone.
     *
     * @throws DatastoreErrorException
     */
    public function bindToEveryStoreWhenUnbound(string $currency): void;

    /**
     * Removes every binding a currency has, as when it is deleted.
     *
     * @throws DatastoreErrorException
     */
    public function release(string $currency): void;
}
