<?php

namespace Siren\Programs\Service\Services;

use Siren\Vendor\PHPNomad\Di\Interfaces\InstanceProvider;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Programs\Core\Events\PostConversionActionRegistryInitiated;
use Siren\Programs\Core\Interfaces\PostConversionActionStrategy;
use Siren\Programs\Core\Interfaces\PostConversionActionStrategyProvider as PostConversionActionStrategyProviderContract;
use Siren\Programs\Core\Registries\PostConversionActionRegistry;

/**
 * Lazily initialises the {@see PostConversionActionRegistry} the first time any accessor is
 * called, then caches the registered set for the lifetime of the request. Mirrors the
 * pattern in {@see \Siren\Engagements\Service\Services\EngagementTriggerStrategyProviderService}.
 */
class PostConversionActionStrategyProvider implements PostConversionActionStrategyProviderContract
{
    protected PostConversionActionRegistry $registry;
    protected EventStrategy $events;
    protected bool $registryInitiated = false;
    protected InstanceProvider $provider;

    public function __construct(PostConversionActionRegistry $registry, EventStrategy $events, InstanceProvider $provider)
    {
        $this->events = $events;
        $this->registry = $registry;
        $this->provider = $provider;
    }

    private function initRegistry(): self
    {
        if (!$this->registryInitiated) {
            $this->events->broadcast(new PostConversionActionRegistryInitiated($this->registry, $this->provider));
            $this->registryInitiated = true;
        }

        return $this;
    }

    public function get(string $id): ?PostConversionActionStrategy
    {
        return $this->initRegistry()->registry->get($id);
    }

    /**
     * @return string[]
     */
    public function getKeys(): array
    {
        return $this->initRegistry()->registry->getKeys();
    }

    /**
     * @return PostConversionActionStrategy[]
     */
    public function getAll(): array
    {
        return $this->initRegistry()->registry->getAll();
    }
}
