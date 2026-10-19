<?php

namespace Siren\Inbound\Core;

use Siren\Vendor\PHPNomad\Di\Interfaces\CanSetContainer;
use Siren\Vendor\PHPNomad\Di\Traits\HasSettableContainer;
use Siren\Vendor\PHPNomad\Loader\Interfaces\HasClassDefinitions;

/**
 * Core layer initializer for the Inbound domain.
 *
 * The Inbound domain receives webhooks pushed by external platforms
 * (Stripe, Shopify, ...) and maps them into Siren domain events. Platform
 * bindings for the auth middleware and URL provider live with the platform
 * (e.g., SaaSInitializer) — this initializer intentionally binds nothing so
 * platform bindings, which load earlier, are never overwritten
 * (container bindings are last-write-wins).
 */
final class Initializer implements CanSetContainer, HasClassDefinitions
{
    use HasSettableContainer;

    /**
     * Gets the class definitions (interface to implementation bindings).
     *
     * @return array<class-string, class-string|array<class-string>>
     */
    public function getClassDefinitions(): array
    {
        return [];
    }
}
