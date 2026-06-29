<?php

namespace Siren\Opportunities\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Opportunities\Core\Interfaces\OpportunityTriggerStrategy;
use Siren\Opportunities\Core\Registries\OpportunityTriggerRegistry;

class OpportunityTriggerRegistryInitiated implements Event
{
    protected OpportunityTriggerRegistry $registry;

    public function __construct(OpportunityTriggerRegistry $registry)
    {
        $this->registry = $registry;
    }

    public function deleteStrategy(string $id)
    {
        $this->registry->delete($id);
    }

    /**
     * Registers an opportunity trigger strategy in the registry.
     *
     * @param class-string<OpportunityTriggerStrategy> $strategyClass The fully qualified class name of the strategy.
     * @param callable $constructor A callback function that builds and returns the strategy instance.
     * @return void
     * @see OpportunityTriggerRegistry
     */
    public function addStrategy(string $strategyClass, callable $constructor): void
    {
        $this->registry->set($strategyClass::getId(), $constructor);
    }

    public static function getId(): string
    {
        return 'opportunity_trigger_registry_initiated';
    }
}