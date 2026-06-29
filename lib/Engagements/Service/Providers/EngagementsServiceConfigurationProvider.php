<?php

namespace Siren\Engagements\Service\Providers;

use Siren\Vendor\PHPNomad\Rest\Interfaces\HasEndpointBase;

/**
 * Configuration provider for Engagements REST endpoints.
 *
 * Provides the base URL path for all engagement-related REST endpoints.
 */
class EngagementsServiceConfigurationProvider implements HasEndpointBase
{
    /**
     * Returns the base endpoint path for engagements REST API.
     *
     * @return string The endpoint base path '/engagements'
     */
    public function getEndpointBase(): string
    {
        return '/engagements';
    }
}
