<?php

namespace Siren\Distributions\Core\Events;

use Siren\Vendor\PHPNomad\Di\Interfaces\InstanceProvider;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Distributions\Core\Interfaces\DistributionIncentiveResolver;
use Siren\Distributions\Service\Registries\DistributionIncentiveResolverRegistry;

class DistributionIncentiveResolverRegistryInitiated implements Event
{
    protected DistributionIncentiveResolverRegistry $registry;
    protected InstanceProvider $provider;

    public function __construct(DistributionIncentiveResolverRegistry $registry, InstanceProvider $provider)
    {
        $this->registry = $registry;
        $this->provider = $provider;
    }

    public function deleteStrategy(string $id)
    {
        $this->registry->delete($id);
    }

    /**
     * Registers a distribution incentive resolver strategy by adding it to the registry with its unique identifier as the key.
     *
     * @param class-string<DistributionIncentiveResolver> $strategyClass The fully qualified class name of the resolver strategy to register.
     * @return void
     */
    public function addStrategy(string $strategyClass): void
    {
        $this->registry->set($strategyClass::getId(), fn() => $this->provider->get($strategyClass));
    }

    /**
     * Retrieves the unique event identifier for distribution incentive resolver registry initialization events.
     *
     * @return string The event ID 'distribution_incentive_resolver_trigger_registry_initiated'.
     */
    public static function getId(): string
    {
        return 'distribution_incentive_resolver_trigger_registry_initiated';
    }
}
