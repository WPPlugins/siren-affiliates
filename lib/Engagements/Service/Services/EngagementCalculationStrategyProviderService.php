<?php

namespace Siren\Engagements\Service\Services;

use Siren\Vendor\PHPNomad\Di\Interfaces\InstanceProvider;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Engagements\Core\Events\EngagementCalculationRegistryInitiated;
use Siren\Engagements\Core\Interfaces\EngagementCalculationStrategy;
use Siren\Engagements\Core\Interfaces\EngagementCalculationStrategyProviderService as EngagementCalculationStrategyProviderServiceInterface;
use Siren\Engagements\Core\Registries\EngagementCalculationRegistry;

/**
 * Provider for {@see EngagementCalculationStrategy} instances. Broadcasts
 * {@see EngagementCalculationRegistryInitiated} on first read so every
 * tier's registration listener gets a chance to contribute, then walks
 * the registry on demand. Same shape as
 * {@see EngagementTriggerStrategyProviderService}.
 */
class EngagementCalculationStrategyProviderService implements EngagementCalculationStrategyProviderServiceInterface
{
    protected EngagementCalculationRegistry $registry;
    protected EventStrategy $events;
    protected InstanceProvider $provider;
    protected bool $registryInitiated = false;

    public function __construct(
        EngagementCalculationRegistry $registry,
        EventStrategy                 $events,
        InstanceProvider              $provider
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
            new EngagementCalculationRegistryInitiated($this->registry, $this->provider)
        );
        $this->registryInitiated = true;
    }

    public function get(string $id): ?EngagementCalculationStrategy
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
