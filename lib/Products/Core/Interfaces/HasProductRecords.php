<?php

namespace Siren\Products\Core\Interfaces;

use Siren\Commerce\Models\StoreProduct;

/**
 * Implemented by integrations that can list the products their store has.
 *
 * Siren reads it only to import a store's products: once when Siren first
 * keeps product records, and again when the merchant asks for a resync. It
 * never reads it to answer a request. Core finds the integrations that have
 * it through the extension registry, as it finds transaction sources
 * ({@see \Siren\Transactions\Core\Interfaces\HasTransactionSources}), so core
 * never names a platform.
 */
interface HasProductRecords
{
    /**
     * The integration's own id, as its sales and product events name it,
     * such as `wc` or `edd`.
     */
    public function getProductIntegration(): string;

    /**
     * How many products {@see self::getProductRecords()} lists in all.
     */
    public function countProductRecords(): int;

    /**
     * One page of the store's products, oldest first, including those it no
     * longer offers, such as trashed ones.
     *
     * @return list<StoreProduct>
     */
    public function getProductRecords(int $offset, int $limit): array;
}
