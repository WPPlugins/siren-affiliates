<?php

namespace Siren\Distributions\Core;

use Siren\Vendor\PHPNomad\Events\Interfaces\HasListeners;
use Siren\Vendor\PHPNomad\Facade\Interfaces\HasFacades;
use Siren\Vendor\PHPNomad\Tasks\Interfaces\HasTaskHandlers;
use Siren\Distributions\Core\Events\AllocationCompleted;
use Siren\Distributions\Core\Events\DistributionCompleted;
use Siren\Distributions\Core\Events\DistributionHeartbeatInitialized;
use Siren\Distributions\Core\Events\DistributionIncentiveResolverRegistryInitiated;
use Siren\Distributions\Core\Events\DistributionResolverRegistryInitiated;
use Siren\Distributions\Core\Events\DistributorResolverRegistryInitiated;
use Siren\Distributions\Core\Facades\Distributors;
use Siren\Distributions\Core\Facades\Distributions;
use Siren\Distributions\Core\Handlers\AllocateDistribution;
use Siren\Distributions\Core\Handlers\HandleDistributionCompletion;
use Siren\Distributions\Core\Handlers\MarkAllocationObligationAsPending;
use Siren\Distributions\Core\Handlers\RegisterCoreDistributionIncentiveResolvers;
use Siren\Distributions\Core\Handlers\ScheduleDistributions;
use Siren\Distributions\Core\Listeners\DispatchPostAllocationActions;
use Siren\Distributions\Core\Listeners\RegisterCoreDistributionResolvers;
use Siren\Distributions\Core\Listeners\RegisterCoreDistributorResolvers;
use Siren\Distributions\Core\Listeners\RegisterDistributionFieldStrategies;
use Siren\Distributions\Core\Listeners\RegisterDistributorFieldStrategies;
use Siren\Distributions\Core\Tasks\CompleteDistribution;
use Siren\Fields\Core\Events\FieldStrategyRegistryInitiated;

class Initializer implements HasFacades, HasListeners, HasTaskHandlers
{
    public function getFacades(): array
    {
        return [
            Distributions::instance(),
            Distributors::instance(),
        ];
    }

    public function getListeners(): array
    {
        return [
            DistributionIncentiveResolverRegistryInitiated::class => RegisterCoreDistributionIncentiveResolvers::class,
            DistributionHeartbeatInitialized::class => ScheduleDistributions::class,
            DistributionCompleted::class => AllocateDistribution::class,
            AllocationCompleted::class => [
                MarkAllocationObligationAsPending::class,
                // Single choke point for all post-allocation side effects on the distributor
                // side. Empty registry by default — strategies must register on
                // PostAllocationActionRegistryInitiated to be dispatched.
                DispatchPostAllocationActions::class,
            ],
            DistributorResolverRegistryInitiated::class => RegisterCoreDistributorResolvers::class,
            DistributionResolverRegistryInitiated::class => RegisterCoreDistributionResolvers::class,
            FieldStrategyRegistryInitiated::class => [
                RegisterDistributorFieldStrategies::class,
                RegisterDistributionFieldStrategies::class,
            ],
        ];
    }

    public function getTaskHandlers(): array
    {
        return [
            CompleteDistribution::class => HandleDistributionCompletion::class
        ];
    }
}
