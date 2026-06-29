<?php

namespace Siren\Distributions\Service\Providers;

use Siren\Vendor\PHPNomad\Rest\Interfaces\HasEndpointBase;

/**
 * Configuration provider for Distributions REST API endpoints.
 *
 * Provides the base URL path for all Distribution-related REST endpoints.
 */
class DistributionsServiceConfigurationProvider implements HasEndpointBase
{
    /**
     * Returns the base endpoint path for Distribution REST operations.
     *
     * @return string The base endpoint path
     */
    public function getEndpointBase(): string
    {
        return '/distributions';
    }
}
