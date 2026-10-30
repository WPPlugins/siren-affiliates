<?php

namespace Siren\StoreRecords\Service\Services;

use Siren\StoreRecords\Core\Interfaces\ReachableProperties;

/**
 * A standalone install is one store, so its members reach all of it.
 */
class EveryPropertyReachable implements ReachableProperties
{
    public function getReachablePropertyIds(): ?array
    {
        return null;
    }
}
