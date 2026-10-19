<?php

namespace Siren\Integrations\Service;

use Siren\Vendor\PHPNomad\Di\Interfaces\CanSetContainer;
use Siren\Vendor\PHPNomad\Di\Traits\HasSettableContainer;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasControllers;
use Siren\Integrations\Service\Rest\ListIntegrationCatalog;

/**
 * Service initializer for the Integrations directory.
 *
 * Registers the catalog endpoint that powers the in-app Integrations screen:
 * Beacon's connector catalog, proxied and annotated with the org's live
 * connect-state. SaaS-only wiring (like Inbound) — self-hosted WordPress has no
 * webhook connectors to connect and integrates through installed plugins instead.
 *
 * The connect-state service and Beacon catalog strategy are concrete classes with
 * resolvable dependencies, so they autowire; only the controller needs declaring.
 */
final class Initializer implements CanSetContainer, HasControllers
{
    use HasSettableContainer;

    /**
     * @return array<class-string>
     */
    public function getControllers(): array
    {
        return [
            ListIntegrationCatalog::class,
        ];
    }
}
