<?php

namespace Siren\Docs\Service\Providers;

use Siren\Vendor\PHPNomad\Rest\Interfaces\HasEndpointBase;

/**
 * Configuration provider for the Docs REST endpoints.
 */
class DocsServiceConfigurationProvider implements HasEndpointBase
{
    /**
     * @inheritDoc
     */
    public function getEndpointBase(): string
    {
        return '/docs';
    }
}
