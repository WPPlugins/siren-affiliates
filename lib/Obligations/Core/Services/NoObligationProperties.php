<?php

namespace Siren\Obligations\Core\Services;

use Siren\Obligations\Core\Interfaces\ObligationProperties;

/**
 * Rewards that belong to no property, on a platform without properties.
 */
class NoObligationProperties implements ObligationProperties
{
    public function sharedBy(array $obligationIds): ?int
    {
        return null;
    }
}
