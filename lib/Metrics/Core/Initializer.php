<?php

namespace Siren\Metrics\Core;

use Siren\Vendor\PHPNomad\Events\Interfaces\HasListeners;
use Siren\Vendor\PHPNomad\Facade\Interfaces\HasFacades;
use Siren\Metrics\Core\Events\DistributorEligibilityResolverRegistryInitiated;
use Siren\Metrics\Core\Events\MetricCalculationRegistryInitiated;
use Siren\Metrics\Core\Facades\Metrics;
use Siren\Metrics\Core\Listeners\RegisterCoreDistributorEligibilityResolvers;
use Siren\Metrics\Core\Listeners\RegisterCoreMetricCalculations;

class Initializer implements HasFacades, HasListeners
{

    public function getFacades(): array
    {
        return [
            Metrics::instance()
        ];
    }

    public function getListeners(): array
    {
        return [
            DistributorEligibilityResolverRegistryInitiated::class => RegisterCoreDistributorEligibilityResolvers::class,
            MetricCalculationRegistryInitiated::class => RegisterCoreMetricCalculations::class,
        ];
    }
}
