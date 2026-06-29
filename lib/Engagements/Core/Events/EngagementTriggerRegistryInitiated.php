<?php

namespace Siren\Engagements\Core\Events;

use Siren\Vendor\PHPNomad\Di\Interfaces\InstanceProvider;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Engagements\Core\Interfaces\EngagementTriggerStrategy;
use Siren\Engagements\Core\Registries\EngagementTriggerRegistry;

class EngagementTriggerRegistryInitiated implements Event
{
    protected EngagementTriggerRegistry $registry;
    protected InstanceProvider $provider;

    public function __construct(EngagementTriggerRegistry $registry, InstanceProvider $provider)
    {
        $this->registry = $registry;
        $this->provider = $provider;
    }

    /**
     * Removes an engagement trigger strategy from the registry by its unique identifier.
     *
     * @param string $id The unique identifier of the strategy to remove.
     * @return void
     *
     * @see addStrategy()
     * @see EngagementTriggerRegistry::delete()
     */
    public function deleteStrategy(string $id)
    {
        $this->registry->delete($id);
    }

    /**
     * Registers an engagement trigger strategy implementation in the registry.
     *
     * @param class-string<EngagementTriggerStrategy> $strategyClass The fully-qualified class name of the strategy to register.
     * @return void
     */
    public function addStrategy(string $strategyClass): void
    {
        $this->registry->set($strategyClass::getId(), fn() => $this->provider->get($strategyClass));
    }

    /**
     * @inheritDoc
     */
    public static function getId(): string
    {
        return 'engagement_trigger_registry_initiated';
    }
}