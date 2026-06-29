<?php

namespace Siren\Engagements\Service\Services;

use Siren\Vendor\PHPNomad\Di\Interfaces\InstanceProvider;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Engagements\Core\Events\EngagementTriggerRegistryInitiated;
use Siren\Engagements\Core\Interfaces\EngagementTriggerStrategy;
use Siren\Engagements\Core\Registries\EngagementTriggerRegistry;
use Siren\Engagements\Core\Interfaces\EngagementTriggerStrategyProviderService as EngagementStrategyProviderServiceInterface;

class EngagementTriggerStrategyProviderService implements EngagementStrategyProviderServiceInterface
{
    protected EngagementTriggerRegistry $registry;
    protected EventStrategy $events;
    protected bool $registryInitiated = false;
    protected InstanceProvider $provider;

    public function __construct(EngagementTriggerRegistry $registry, EventStrategy $events, InstanceProvider $provider)
    {
        $this->events = $events;
        $this->registry = $registry;
        $this->provider = $provider;
    }

    /**
     * Sets up the currency registry.
     *
     * @return $this
     */
    private function initRegistry()
    {
        if(!$this->registryInitiated) {
            $this->events->broadcast(new EngagementTriggerRegistryInitiated($this->registry, $this->provider));
            $this->registryInitiated = true;
        }

        return $this;
    }

    /**
     * {@inheritdoc}
     */
    public function get(string $id): ?EngagementTriggerStrategy
    {
        return $this->initRegistry()->registry->get($id);
    }

    /**
     * @inheritDoc
     */
    public function getKeys(): array
    {
        return $this->initRegistry()->registry->getKeys();
    }

    /**
     * @inheritDoc
     */
    public function getAll(): array
    {
        return $this->initRegistry()->registry->getAll();
    }
}