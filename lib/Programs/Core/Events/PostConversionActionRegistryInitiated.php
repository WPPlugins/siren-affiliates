<?php

namespace Siren\Programs\Core\Events;

use Siren\Vendor\PHPNomad\Di\Interfaces\InstanceProvider;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Programs\Core\Interfaces\PostConversionActionStrategy;
use Siren\Programs\Core\Registries\PostConversionActionRegistry;

/**
 * Lazy-fired registration event for {@see PostConversionActionStrategy} implementations.
 *
 * Broadcast by {@see PostConversionActionStrategyProvider::initRegistry()} the first time
 * any strategy lookup happens. Listeners (typically tier-specific Initializers) use
 * {@see addStrategy()} to register their concrete classes. The registry is class-string
 * indexed by strategy id and resolves via the InstanceProvider so DI dependencies stay intact.
 */
final class PostConversionActionRegistryInitiated implements Event
{
    protected readonly PostConversionActionRegistry $registry;
    protected readonly InstanceProvider $provider;

    public function __construct(PostConversionActionRegistry $registry, InstanceProvider $provider)
    {
        $this->registry = $registry;
        $this->provider = $provider;
    }

    /**
     * Removes a strategy from the registry by id. Useful when a tier wants to override or
     * unregister something a lower tier added.
     */
    public function deleteStrategy(string $id): void
    {
        $this->registry->delete($id);
    }

    /**
     * Registers a post-conversion action strategy implementation in the registry.
     *
     * @param class-string<PostConversionActionStrategy> $strategyClass
     */
    public function addStrategy(string $strategyClass): void
    {
        $this->registry->set($strategyClass::getId(), fn() => $this->provider->get($strategyClass));
    }

    public static function getId(): string
    {
        return 'post_conversion_action_registry_initiated';
    }
}
