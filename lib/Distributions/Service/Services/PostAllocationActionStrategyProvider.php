<?php

namespace Siren\Distributions\Service\Services;

use Siren\Vendor\PHPNomad\Di\Interfaces\InstanceProvider;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Distributions\Core\Events\PostAllocationActionRegistryInitiated;
use Siren\Distributions\Core\Interfaces\PostAllocationActionStrategy;
use Siren\Distributions\Core\Interfaces\PostAllocationActionStrategyProvider as PostAllocationActionStrategyProviderContract;
use Siren\Distributions\Core\Registries\PostAllocationActionRegistry;

class PostAllocationActionStrategyProvider implements PostAllocationActionStrategyProviderContract
{
    protected PostAllocationActionRegistry $registry;
    protected EventStrategy $events;
    protected bool $registryInitiated = false;
    protected InstanceProvider $provider;

    public function __construct(PostAllocationActionRegistry $registry, EventStrategy $events, InstanceProvider $provider)
    {
        $this->events = $events;
        $this->registry = $registry;
        $this->provider = $provider;
    }

    private function initRegistry(): self
    {
        if (!$this->registryInitiated) {
            $this->events->broadcast(new PostAllocationActionRegistryInitiated($this->registry, $this->provider));
            $this->registryInitiated = true;
        }

        return $this;
    }

    public function get(string $id): ?PostAllocationActionStrategy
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
     * @return PostAllocationActionStrategy[]
     */
    public function getAll(): array
    {
        return $this->initRegistry()->registry->getAll();
    }
}
