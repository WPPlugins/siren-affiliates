<?php

namespace Siren\Metrics\Core\Events;

use Siren\Vendor\PHPNomad\Di\Interfaces\InstanceProvider;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Metrics\Core\Interfaces\MetricTriggerStrategy;
use Siren\Metrics\Core\Interfaces\MetricTypeRegistry;

class MetricTypeRegistryInitiated implements Event
{
    protected MetricTypeRegistry $registry;
    protected InstanceProvider $provider;

    public function __construct(MetricTypeRegistry $registry, InstanceProvider $provider)
    {
        $this->registry = $registry;
        $this->provider = $provider;
    }

    public function deleteStrategy(string $id)
    {
        $this->registry->delete($id);
    }

    /**
     * Registers a metric trigger strategy by adding it to the metric type registry with its unique identifier as the key.
     *
     * @param class-string<MetricTriggerStrategy> $strategyClass The fully qualified class name of the strategy to register.
     * @return void
     */
    public function addStrategy(string $strategyClass): void
    {
        $this->registry->set($strategyClass::getId(), fn() => $this->provider->get($strategyClass));
    }

    /**
     * Retrieves the unique event identifier for metric type registry initialization events.
     *
     * @return string The event ID 'metric_type_registry_initiated'.
     */
    public static function getId(): string
    {
        return 'metric_type_registry_initiated';
    }
}