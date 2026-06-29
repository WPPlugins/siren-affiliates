<?php

namespace Siren\Fulfillments\Service\Providers;

use Siren\Vendor\PHPNomad\Rest\Interfaces\HasEndpointBase;

/**
 * Configuration provider for Payouts REST API endpoints.
 *
 * Provides the base URL path for all Payout-related REST endpoints.
 */
class PayoutsServiceConfigurationProvider implements HasEndpointBase
{
    /**
     * Returns the base endpoint path for Payout REST operations.
     *
     * @return string The base endpoint path
     */
    public function getEndpointBase(): string
    {
        return '/payouts';
    }
}
