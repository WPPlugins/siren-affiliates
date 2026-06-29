<?php

namespace Siren\Incentives\Core\Events;

use Siren\Vendor\PHPNomad\Di\Interfaces\InstanceProvider;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Incentives\Core\Interfaces\Incentive;
use Siren\Incentives\Service\Registries\IncentiveRegistry;

//TODO: THIS PATTERN IS REPEATED IN DIFFERENT PLACES
// SUCH AS EngagementTriggerRegistryInitiated, CollaboratorLocatorRegistryInitiated, and OpportunityLocatorRegistryInitiated
// THERE IS PROBABLY A WAY TO REFACTOR TO REDUCE REPETITION.
class IncentiveRegistryInitiated implements Event
{
    protected IncentiveRegistry $registry;
    protected InstanceProvider $provider;

    public function __construct(IncentiveRegistry $registry, InstanceProvider $provider)
    {
        $this->registry = $registry;
        $this->provider = $provider;
    }

    public function deleteStrategy(string $id)
    {
        $this->registry->delete($id);
    }

    /**
     * Registers an incentive strategy class in the incentive registry for lazy instantiation.
     *
     * @param class-string<Incentive> $strategyClass The fully-qualified class name of the incentive strategy to register.
     * @return void
     * @see IncentiveRegistry
     */
    public function addStrategy(string $strategyClass): void
    {
        $this->registry->set($strategyClass::getId(), fn() => $this->provider->get($strategyClass));
    }

    public static function getId(): string
    {
        return 'incentive_registry_initiated';
    }
}