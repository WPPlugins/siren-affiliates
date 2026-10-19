<?php

namespace Siren\Configs\Service\Providers;

use Siren\Configs\Core\Interfaces\PlatformDefaultCurrency;

/**
 * A platform with no store currency of its own, such as Siren Cloud.
 */
class NoPlatformDefaultCurrency implements PlatformDefaultCurrency
{
    public function getCurrencyCode(): ?string
    {
        return null;
    }
}
