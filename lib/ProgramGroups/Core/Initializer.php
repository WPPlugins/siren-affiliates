<?php

namespace Siren\ProgramGroups\Core;

use Siren\Vendor\PHPNomad\Events\Interfaces\HasListeners;
use Siren\Collaborators\Core\Events\GroupSorterStorageRegistryInitiated;
use Siren\Fields\Core\Events\FieldStrategyRegistryInitiated;
use Siren\ProgramGroups\Core\Events\ProgramGroupResolverRegistryInitiated;
use Siren\ProgramGroups\Core\Listeners\RegisterCoreProgramGroupResolvers;
use Siren\ProgramGroups\Core\Listeners\RegisterProgramGroupFieldStrategies;
use Siren\ProgramGroups\Service\Listeners\SetupCoreGroupSorters;

final class Initializer implements HasListeners
{
    public function getListeners(): array
    {
        return [
            GroupSorterStorageRegistryInitiated::class => SetupCoreGroupSorters::class,
            ProgramGroupResolverRegistryInitiated::class => RegisterCoreProgramGroupResolvers::class,
            FieldStrategyRegistryInitiated::class => RegisterProgramGroupFieldStrategies::class,
        ];
    }
}
