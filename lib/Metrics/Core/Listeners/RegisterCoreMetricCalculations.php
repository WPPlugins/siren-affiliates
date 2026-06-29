<?php

namespace Siren\Metrics\Core\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Metrics\Core\Calculations\FixedMetricCalculation;
use Siren\Metrics\Core\Events\MetricCalculationRegistryInitiated;

/**
 * Registers Core's first-party metric calculation strategies. Right now
 * that's only {@see FixedMetricCalculation} — the default wrapping
 * historical static-value behavior. Higher tiers contribute cascade /
 * walk-strategy-flavored calcs via the same event.
 *
 * @implements CanHandle<MetricCalculationRegistryInitiated>
 */
class RegisterCoreMetricCalculations implements CanHandle
{
    public function handle(Event $event): void
    {
        if (!$event instanceof MetricCalculationRegistryInitiated) {
            return;
        }

        $event->addCalculationStrategy(FixedMetricCalculation::class);
    }
}
