<?php

namespace Siren\Obligations\Core;

use Siren\Vendor\PHPNomad\Events\Interfaces\HasListeners;
use Siren\Vendor\PHPNomad\Facade\Interfaces\HasFacades;
use Siren\Fields\Core\Events\FieldStrategyRegistryInitiated;
use Siren\Obligations\Core\Events\ObligationResolverRegistryInitiated;
use Siren\Obligations\Core\Facades\Obligations;
use Siren\Obligations\Core\Listeners\RegisterCoreObligationResolvers;
use Siren\Obligations\Core\Listeners\RegisterObligationFieldStrategies;

class Initializer implements HasFacades, HasListeners
{

    public function getFacades(): array
    {
        return [
            Obligations::instance()
        ];
    }

    public function getListeners(): array
    {
        return [
            ObligationResolverRegistryInitiated::class => RegisterCoreObligationResolvers::class,
            FieldStrategyRegistryInitiated::class => RegisterObligationFieldStrategies::class,
        ];
    }
}
