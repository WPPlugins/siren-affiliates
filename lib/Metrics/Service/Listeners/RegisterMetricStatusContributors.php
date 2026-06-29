<?php

namespace Siren\Metrics\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Metrics\Core\Interfaces\MetricCalculationStrategyProviderService;
use Siren\Metrics\Service\Services\MetricTypeRegistryService;
use Siren\Utilities\Core\Events\StatusReportRequested;
use Siren\Utilities\Service\Contributors\RegistryStatusContributor;

/**
 * Contributes the metric-type and metric-calculation registries to the
 * Utilities status report (the Siren debug menu).
 *
 * @implements CanHandle<StatusReportRequested>
 */
class RegisterMetricStatusContributors implements CanHandle
{
    public function __construct(
        protected MetricTypeRegistryService                $metricTypes,
        protected MetricCalculationStrategyProviderService $metricCalculations,
    ) {
    }

    public function handle(Event $event): void
    {
        if (!$event instanceof StatusReportRequested) {
            return;
        }

        $event->addContributor(new RegistryStatusContributor(
            'metric-types',
            'Metric types',
            fn (): array => $this->metricTypes->getAll(),
        ));

        $event->addContributor(new RegistryStatusContributor(
            'metric-calculations',
            'Metric calculation strategies',
            fn (): array => $this->metricCalculations->getAll(),
        ));
    }
}
