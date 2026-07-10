<?php

namespace Siren\Distributions\Core\Events;

use Siren\Vendor\PHPNomad\Di\Interfaces\InstanceProvider;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Distributions\Core\Interfaces\PostAllocationActionStrategy;
use Siren\Distributions\Core\Registries\PostAllocationActionRegistry;

/**
 * Lazy-fired registration event for {@see PostAllocationActionStrategy} implementations.
 *
 * Twin of {@see \Siren\Programs\Core\Events\PostConversionActionRegistryInitiated} on the
 * program side. Broadcast by the strategy provider the first time any registry lookup
 * happens; tier-specific Initializers register their concrete strategies via
 * {@see addStrategy()}.
 */
final class PostAllocationActionRegistryInitiated implements Event
{
    protected readonly PostAllocationActionRegistry $registry;
    protected readonly InstanceProvider $provider;

    public function __construct(PostAllocationActionRegistry $registry, InstanceProvider $provider)
    {
        $this->registry = $registry;
        $this->provider = $provider;
    }

    public function deleteStrategy(string $id): void
    {
        $this->registry->delete($id);
    }

    /**
     * @param class-string<PostAllocationActionStrategy> $strategyClass
     */
    public function addStrategy(string $strategyClass): void
    {
        $this->registry->set($strategyClass::getId(), fn() => $this->provider->get($strategyClass));
    }

    public static function getId(): string
    {
        return 'post_allocation_action_registry_initiated';
    }
}
