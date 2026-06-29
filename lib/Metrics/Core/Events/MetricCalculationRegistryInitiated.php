<?php

namespace Siren\Metrics\Core\Events;

use Siren\Vendor\PHPNomad\Di\Interfaces\InstanceProvider;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Metrics\Core\Interfaces\MetricCalculationStrategy;
use Siren\Metrics\Core\Registries\MetricCalculationRegistry;

/**
 * Broadcast once on first read of {@see \Siren\Metrics\Core\Interfaces\MetricCalculationStrategyProviderService}.
 * Listeners contribute strategies by calling `addCalculationStrategy()`.
 *
 * Mirror of {@see \Siren\Engagements\Core\Events\EngagementCalculationRegistryInitiated}.
 */
class MetricCalculationRegistryInitiated implements Event
{
    protected MetricCalculationRegistry $registry;
    protected InstanceProvider $provider;

    public function __construct(MetricCalculationRegistry $registry, InstanceProvider $provider)
    {
        $this->registry = $registry;
        $this->provider = $provider;
    }

    /**
     * Registers a calculation strategy. Registering the same id twice
     * replaces the prior factory — registry keyed by `$strategyClass::getId()`.
     *
     * @param class-string<MetricCalculationStrategy> $strategyClass
     */
    public function addCalculationStrategy(string $strategyClass): void
    {
        $this->registry->set($strategyClass::getId(), fn() => $this->provider->get($strategyClass));
    }

    public function deleteCalculationStrategy(string $id): void
    {
        $this->registry->delete($id);
    }

    public static function getId(): string
    {
        return 'metric_calculation_registry_initiated';
    }
}
