<?php

namespace Siren\Engagements\Core;

use Siren\Vendor\PHPNomad\Events\Interfaces\HasListeners;
use Siren\Vendor\PHPNomad\Facade\Interfaces\HasFacades;
use Siren\Engagements\Core\Events\EngagementCalculationRegistryInitiated;
use Siren\Engagements\Core\Events\EngagementResolverRegistryInitiated;
use Siren\Engagements\Core\Events\ProgramEligibilityResolverRegistryInitiated;
use Siren\Engagements\Core\Facades\Engagements;
use Siren\Engagements\Core\Listeners\RegisterCoreEngagementCalculations;
use Siren\Engagements\Core\Listeners\RegisterCoreEngagementResolvers;
use Siren\Engagements\Core\Listeners\RegisterCoreProgramEligibilityResolvers;
use Siren\Engagements\Core\Listeners\RegisterEngagementFieldStrategies;
use Siren\Fields\Core\Events\FieldStrategyRegistryInitiated;

class Initializer implements HasFacades, HasListeners
{

    public function getFacades(): array
    {
        return [
            Engagements::instance()
        ];
    }

    public function getListeners(): array
    {
        return [
            EngagementResolverRegistryInitiated::class => RegisterCoreEngagementResolvers::class,
            FieldStrategyRegistryInitiated::class => RegisterEngagementFieldStrategies::class,
            ProgramEligibilityResolverRegistryInitiated::class => RegisterCoreProgramEligibilityResolvers::class,
            EngagementCalculationRegistryInitiated::class => RegisterCoreEngagementCalculations::class,
        ];
    }
}
