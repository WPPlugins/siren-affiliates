<?php

namespace Siren\Metrics\Service\Services;

use Siren\Vendor\PHPNomad\Di\Interfaces\InstanceProvider;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Metrics\Core\Events\MetricCalculationRegistryInitiated;
use Siren\Metrics\Core\Interfaces\MetricCalculationStrategy;
use Siren\Metrics\Core\Interfaces\MetricCalculationStrategyProviderService as MetricCalculationStrategyProviderServiceInterface;
use Siren\Metrics\Core\Registries\MetricCalculationRegistry;

class MetricCalculationStrategyProviderService implements MetricCalculationStrategyProviderServiceInterface
{
    protected MetricCalculationRegistry $registry;
    protected EventStrategy $events;
    protected InstanceProvider $provider;
    protected bool $registryInitiated = false;

    public function __construct(
        MetricCalculationRegistry $registry,
        EventStrategy             $events,
        InstanceProvider          $provider
    ) {
        $this->registry = $registry;
        $this->events = $events;
        $this->provider = $provider;
    }

    private function initRegistry(): void
    {
        if ($this->registryInitiated) {
            return;
        }

        $this->events->broadcast(
            new MetricCalculationRegistryInitiated($this->registry, $this->provider)
        );
        $this->registryInitiated = true;
    }

    public function get(string $id): ?MetricCalculationStrategy
    {
        $this->initRegistry();
        return $this->registry->get($id);
    }

    public function getKeys(): array
    {
        $this->initRegistry();
        return $this->registry->getKeys();
    }

    public function getAll(): array
    {
        $this->initRegistry();
        return $this->registry->getAll();
    }
}
