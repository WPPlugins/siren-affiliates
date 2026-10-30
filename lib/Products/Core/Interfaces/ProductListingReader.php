<?php

namespace Siren\Products\Core\Interfaces;

/**
 * Reads the Siren product a store's listing on this site belongs to, so a
 * product screen can show who earns from it and which other stores sell it.
 *
 * A WordPress install reads its own records. A site connected to Siren Cloud
 * asks Cloud, which answers for the site's own Property.
 */
interface ProductListingReader
{
    /**
     * The product as {@see \Siren\Products\Service\Services\ProductCatalog::present()}
     * shapes it, or null when Siren doesn't know the listing or can't read it.
     *
     * @return array{id: int, name: string, listings: list<array{integration: string, platformId: string|null, removed: bool, propertyId: int}>, owners: list<array{id: int, name: string}>}|null
     */
    public function productOfListing(string $integration, string $platformId): ?array;

    /**
     * Whether the records live in Siren Cloud, so the site edits one of
     * several stores. Its panel then leaves the owners of a product other
     * stores sell to Siren Cloud, where every store's listing shows.
     */
    public function readsFromCloud(): bool;
}
