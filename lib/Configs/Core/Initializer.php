<?php

namespace Siren\Configs\Core;

use Siren\Vendor\PHPNomad\Events\Interfaces\HasListeners;
use Siren\Vendor\PHPNomad\Facade\Interfaces\HasFacades;
use Siren\Configs\Core\Events\CurrencyRegistryInitiated;
use Siren\Configs\Core\Facades\Configs;
use Siren\Configs\Core\Listeners\RegisterCoreCurrencies;

class Initializer implements HasFacades, HasListeners
{
    public function getFacades(): array
    {
        return [
            Configs::instance()
        ];
    }

    public function getListeners(): array
    {
        return [
            CurrencyRegistryInitiated::class => RegisterCoreCurrencies::class,
        ];
    }
}
