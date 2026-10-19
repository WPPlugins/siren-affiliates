<?php

namespace Siren\Inbound\Service\Services;

use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Inbound\Core\Events\InboundSourceRegistryInitiated;
use Siren\Inbound\Core\Interfaces\InboundSourceStrategy;
use Siren\Inbound\Core\Registries\InboundSourceRegistry;

/**
 * Provides access to registered inbound source strategies with lazy initialization.
 *
 * Wraps the InboundSourceRegistry and broadcasts InboundSourceRegistryInitiated
 * on first access so listeners can populate the registry.
 *
 * @see \Siren\Inbound\Core\Registries\InboundSourceRegistry
 * @see \Siren\Inbound\Core\Events\InboundSourceRegistryInitiated
 * @see \Siren\ApiKeys\Service\Services\ApiKeyScopeProviderService For the analogous pattern.
 */
class InboundSourceProviderService
{
    protected InboundSourceRegistry $registry;
    protected EventStrategy $events;
    protected bool $registryInitiated = false;

    public function __construct(
        InboundSourceRegistry $registry,
        EventStrategy         $events
    ) {
        $this->registry = $registry;
        $this->events = $events;
    }

    /**
     * Initializes the registry by broadcasting the initiation event.
     *
     * @return $this
     */
    private function initRegistry(): self
    {
        if (!$this->registryInitiated) {
            $this->events->broadcast(new InboundSourceRegistryInitiated($this->registry));
            $this->registryInitiated = true;
        }

        return $this;
    }

    /**
     * Gets the inbound source strategy for the given slug, if registered.
     *
     * The registry resolves stored callables to instances on first access
     * ({@see \PHPNomad\Registry\Traits\WithGet::get()}), so this returns the
     * strategy instance directly.
     *
     * @param string $slug The source slug (e.g., 'stripe').
     * @return InboundSourceStrategy|null
     */
    public function get(string $slug): ?InboundSourceStrategy
    {
        $strategy = $this->initRegistry()->registry->get($slug);

        return $strategy instanceof InboundSourceStrategy ? $strategy : null;
    }

    /**
     * Gets all registered source slugs.
     *
     * @return string[]
     */
    public function getSlugs(): array
    {
        return $this->initRegistry()->registry->getKeys();
    }
}
