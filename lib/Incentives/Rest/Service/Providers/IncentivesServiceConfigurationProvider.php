<?php

namespace Siren\Incentives\Rest\Service\Providers;

use Siren\Vendor\PHPNomad\Rest\Interfaces\HasEndpointBase;

/**
 * Configuration provider for Incentives REST endpoints.
 *
 * Provides the base URL path for all incentive-related REST endpoints.
 */
class IncentivesServiceConfigurationProvider implements HasEndpointBase
{
    /**
     * Returns the base endpoint path for incentives REST API.
     *
     * @return string The endpoint base path '/incentives'
     */
    public function getEndpointBase(): string
    {
        return '/incentives';
    }
}
