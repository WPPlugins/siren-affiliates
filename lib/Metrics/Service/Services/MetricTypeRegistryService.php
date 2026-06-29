<?php

namespace Siren\Metrics\Service\Services;

use Siren\Vendor\PHPNomad\Cache\Services\CacheableService;
use Siren\Vendor\PHPNomad\Di\Interfaces\InstanceProvider;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Metrics\Core\Events\MetricTypeRegistryInitiated;
use Siren\Metrics\Core\Interfaces\MetricTriggerStrategy;
use Siren\Metrics\Core\Interfaces\MetricTypeRegistry;
use Siren\Metrics\Core\Interfaces\MetricTypeStorageService;

class MetricTypeRegistryService implements MetricTypeStorageService
{
    protected CacheableService $cache;
    protected EventStrategy $events;
    protected bool $ran = false;
    protected MetricTypeRegistry $storage;
    protected InstanceProvider $provider;

    public function __construct(EventStrategy $events, InstanceProvider $provider, MetricTypeRegistry $storage)
    {
        $this->events = $events;
        $this->storage = $storage;
        $this->provider = $provider;
    }

    /**
     * Initializes the registry.
     * @return $this
     */
    private function initRegistry()
    {
        if (!$this->ran) {
            $this->events->broadcast(new MetricTypeRegistryInitiated($this->storage, $this->provider));
            $this->ran = true;
        }

        return $this;
    }

    /**
     * Retrieves a metric trigger strategy by its ID from the registry.
     *
     * Ensures the registry is initialized before attempting to retrieve the strategy.
     * If the retrieved instance is a valid MetricTriggerStrategy, it is returned; otherwise, null is returned.
     *
     * @param string $id The unique identifier of the metric trigger strategy to retrieve.
     * @return MetricTriggerStrategy|null The metric trigger strategy if found and valid, null otherwise.
     */
    public function get(string $id): ?MetricTriggerStrategy
    {
        $instance = $this->initRegistry()->storage->get($id);

        if ($instance instanceof MetricTriggerStrategy) {
            return $instance;
        }

        return null;
    }

    /**
     * @inheritDoc
     */
    public function getKeys(): array
    {
        return $this->initRegistry()->storage->getKeys();
    }

    /**
     * @inheritDoc
     */
    public function getAll(): array
    {
        return $this->initRegistry()->storage->getAll();
    }
}