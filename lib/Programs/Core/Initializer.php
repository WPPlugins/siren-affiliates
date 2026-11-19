<?php

namespace Siren\Programs\Core;

use Siren\Vendor\PHPNomad\Loader\Interfaces\HasClassDefinitions;
use Siren\Vendor\PHPNomad\Events\Interfaces\HasListeners;
use Siren\Vendor\PHPNomad\Facade\Interfaces\HasFacades;
use Siren\Fields\Core\Events\FieldStrategyRegistryInitiated;
use Siren\Programs\Core\Events\ProgramResolverRegistryInitiated;
use Siren\Programs\Core\Facades\Programs;
use Siren\Programs\Core\Interfaces\ProgramNameAudience;
use Siren\Programs\Core\Listeners\RegisterCoreProgramResolvers;
use Siren\Programs\Core\Listeners\RegisterProgramFieldStrategies;
use Siren\Programs\Core\Services\EveryoneReadsProgramNames;

final class Initializer implements HasClassDefinitions, HasFacades, HasListeners
{
    public function getClassDefinitions(): array
    {
        return [
            // Everyone reads program names. Siren Cloud rebinds this in a
            // service initializer, which loads after every core one (A164).
            EveryoneReadsProgramNames::class => ProgramNameAudience::class,
        ];
    }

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
