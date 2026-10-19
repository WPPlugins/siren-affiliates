<?php

namespace Siren\Fulfillments\Rest\Service\Providers;

use Siren\Vendor\PHPNomad\Rest\Interfaces\HasEndpointBase;

/**
 * Configuration provider for Fulfillments REST API endpoints.
 *
 * Provides the base URL path for all Fulfillment-related REST endpoints.
 */
class FulfillmentsServiceConfigurationProvider implements HasEndpointBase
{
    /**
     * Returns the base endpoint path for Fulfillment REST operations.
     *
     * @return string The base endpoint path
     */
    public function getEndpointBase(): string
    {
        return '/fulfillments';
    }
}
