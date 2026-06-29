<?php

namespace Siren\Distributions\Service\Providers;

use Siren\Vendor\PHPNomad\Rest\Interfaces\HasEndpointBase;

/**
 * Configuration provider for Distributors REST API endpoints.
 *
 * Provides the base URL path for all Distributor-related REST endpoints.
 */
class DistributorsServiceConfigurationProvider implements HasEndpointBase
{
    /**
     * Returns the base endpoint path for Distributor REST operations.
     *
     * @return string The base endpoint path
     */
    public function getEndpointBase(): string
    {
        return '/distributors';
    }
}
