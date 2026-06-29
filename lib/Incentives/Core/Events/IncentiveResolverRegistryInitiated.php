<?php

namespace Siren\Incentives\Core\Events;

use Siren\Vendor\PHPNomad\Di\Interfaces\InstanceProvider;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Incentives\Core\Interfaces\Incentive;
use Siren\Incentives\Service\Registries\IncentiveRegistry;
use Siren\Incentives\Service\Registries\IncentiveResolverRegistry;

class IncentiveResolverRegistryInitiated implements Event
{
    protected IncentiveResolverRegistry $registry;
    protected InstanceProvider $provider;

    public function __construct(IncentiveResolverRegistry $registry, InstanceProvider $provider)
    {
        $this->registry = $registry;
        $this->provider = $provider;
    }

    public function deleteStrategy(string $id)
    {
        $this->registry->delete($id);
    }

    /**
     * Registers an incentive resolver strategy class in the registry, making it available for dependency injection.
     *
     * @param class-string<Incentive> $strategyClass The fully qualified class name of the resolver strategy to register.
     * @return void
     * @see IncentiveResolverRegistry
     */
    public function addStrategy(string $strategyClass): void
    {
        $this->registry->set($strategyClass::getId(), fn() => $this->provider->get($strategyClass));
    }

    public static function getId(): string
    {
        return 'incentive_resolver_trigger_registry_initiated';
    }
}