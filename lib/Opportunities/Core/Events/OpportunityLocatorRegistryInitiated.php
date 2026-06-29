<?php

namespace Siren\Opportunities\Core\Events;

use Siren\Vendor\PHPNomad\Di\Interfaces\InstanceProvider;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Opportunities\Core\Interfaces\OpportunityLocator;
use Siren\Opportunities\Core\Registries\OpportunityLocatorRegistry;

class OpportunityLocatorRegistryInitiated implements Event
{
    protected OpportunityLocatorRegistry $registry;
    protected InstanceProvider $provider;

    public function __construct(OpportunityLocatorRegistry $registry, InstanceProvider $instanceProvider)
    {
        $this->registry = $registry;
        $this->provider = $instanceProvider;
    }

    public function deleteLocator(string $id)
    {
        $this->registry->delete($id);
    }

    /**
     * Registers an opportunity locator class in the registry, making it available for dependency injection.
     *
     * @param class-string<OpportunityLocator> $locatorClass The fully qualified class name of the locator to register.
     * @return void
     * @see OpportunityLocatorRegistry
     */
    public function addLocator(string $locatorClass): void
    {
        $this->registry->set($locatorClass::getId(), fn() => $this->provider->get($locatorClass));
    }

    public static function getId(): string
    {
        return 'opportunity_locator_registry_initiated';
    }
}