<?php

namespace Siren\Engagements\Core\Events;

use Siren\Vendor\PHPNomad\Di\Interfaces\InstanceProvider;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Engagements\Core\Interfaces\EngagementCalculationStrategy;
use Siren\Engagements\Core\Registries\EngagementCalculationRegistry;

/**
 * Broadcast once on first read of {@see \Siren\Engagements\Core\Interfaces\EngagementCalculationProviderService}.
 * Listeners contribute calculation strategies by calling `addCalculation()`.
 *
 * Mirrors {@see EngagementTriggerRegistryInitiated} — same lazy-factory
 * registration pattern, keyed by `$calcClass::getId()`.
 */
class EngagementCalculationRegistryInitiated implements Event
{
    protected EngagementCalculationRegistry $registry;
    protected InstanceProvider $provider;

    public function __construct(EngagementCalculationRegistry $registry, InstanceProvider $provider)
    {
        $this->registry = $registry;
        $this->provider = $provider;
    }

    /**
     * Registers a calculation strategy in the registry. Registering the
     * same id twice replaces the prior factory — the registry is keyed by
     * `$strategyClass::getId()`, last writer wins.
     *
     * @param class-string<EngagementCalculationStrategy> $strategyClass
     */
    public function addCalculationStrategy(string $strategyClass): void
    {
        $this->registry->set($strategyClass::getId(), fn() => $this->provider->get($strategyClass));
    }

    /**
     * Removes a calculation strategy from the registry by its id.
     */
    public function deleteCalculationStrategy(string $id): void
    {
        $this->registry->delete($id);
    }

    public static function getId(): string
    {
        return 'engagement_calculation_registry_initiated';
    }
}
