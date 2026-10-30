<?php

namespace Siren\StoreRecords\Core\Interfaces;

/**
 * What a merchant calls each store, for places that show a store by name to
 * someone who can't list the stores, such as the collaborator portal.
 */
interface StoreNames
{
    /**
     * The store's name, or null when it has none to show, such as the one
     * store of a WordPress site.
     */
    public function nameOf(int $propertyId): ?string;
}
