<?php

namespace Siren\StoreRecords\Service\Services;

use Siren\StoreRecords\Core\Interfaces\StoreNames;

/**
 * A standalone WordPress site is one store, so it names none.
 */
class SingleStoreNames implements StoreNames
{
    public function nameOf(int $propertyId): ?string
    {
        return null;
    }
}
