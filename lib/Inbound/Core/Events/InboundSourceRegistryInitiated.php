<?php

namespace Siren\Inbound\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Inbound\Core\Interfaces\InboundSourceStrategy;
use Siren\Inbound\Core\Registries\InboundSourceRegistry;

/**
 * Event broadcast when the InboundSourceRegistry is ready for registration.
 *
 * Listeners register their inbound source strategies here, enabling
 * additional sources (Shopify, Paddle, ...) to plug in from other domains
 * or premium tiers without modifying the Inbound domain. Register callables
 * so strategies are only instantiated when a request actually targets them.
 *
 * @see \Siren\Inbound\Core\Registries\InboundSourceRegistry
 * @see \Siren\Inbound\Service\Listeners\RegisterCoreInboundSources
 */
final class InboundSourceRegistryInitiated implements Event
{
    /**
     * @param InboundSourceRegistry $registry The registry to add sources to.
     */
    public function __construct(protected readonly InboundSourceRegistry $registry)
    {
    }

    /**
     * Adds an inbound source to the registry.
     *
     * @param string $slug The source slug (e.g., 'stripe').
     * @param callable(): InboundSourceStrategy $source Callable that returns the strategy instance.
     * @return void
     *
     * @see InboundSourceRegistry::set()
     */
    public function addSource(string $slug, callable $source): void
    {
        $this->registry->set($slug, $source);
    }

    /**
     * Removes an inbound source from the registry.
     *
     * @param string $slug The slug of the source to remove.
     * @return void
     *
     * @see InboundSourceRegistry::delete()
     */
    public function deleteSource(string $slug): void
    {
        $this->registry->delete($slug);
    }

    /**
     * @inheritDoc
     */
    public static function getId(): string
    {
        return 'inbound_source_registry_initiated';
    }
}
