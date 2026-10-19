<?php

namespace Siren\Programs\Core;

use Siren\Vendor\PHPNomad\Events\Interfaces\HasListeners;
use Siren\Vendor\PHPNomad\Facade\Interfaces\HasFacades;
use Siren\Fields\Core\Events\FieldStrategyRegistryInitiated;
use Siren\Programs\Core\Events\ProgramResolverRegistryInitiated;
use Siren\Programs\Core\Facades\Programs;
use Siren\Programs\Core\Listeners\RegisterCoreProgramResolvers;
use Siren\Programs\Core\Listeners\RegisterProgramFieldStrategies;

final class Initializer implements HasFacades, HasListeners
{
    public function getFacades(): array
    {
        return [
            Programs::instance(),
        ];
    }

    public function getListeners(): array
    {
        return [
            ProgramResolverRegistryInitiated::class => RegisterCoreProgramResolvers::class,
            FieldStrategyRegistryInitiated::class => RegisterProgramFieldStrategies::class,
        ];
    }
}
