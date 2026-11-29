<?php

namespace Siren\Customers\Service\Services;

use Siren\Customers\Core\Interfaces\SaleBuyerHold;

/**
 * Lets a sale name its buyer. A site that runs its own engine scores its
 * own sales, so the buyer's links must be on the opportunity first.
 */
class NoSaleBuyerHold implements SaleBuyerHold
{
    public function reason(): ?string
    {
        return null;
    }
}
