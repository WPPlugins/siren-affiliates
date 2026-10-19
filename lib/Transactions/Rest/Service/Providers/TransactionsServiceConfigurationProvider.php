<?php

namespace Siren\Transactions\Rest\Service\Providers;

use Siren\Vendor\PHPNomad\Rest\Interfaces\HasEndpointBase;

/**
 * Configuration provider for Transactions REST API endpoints.
 *
 * Provides the base URL path for all Transaction-related REST endpoints.
 */
class TransactionsServiceConfigurationProvider implements HasEndpointBase
{
    /**
     * Returns the base endpoint path for Transaction REST operations.
     *
     * @return string The base endpoint path
     */
    public function getEndpointBase(): string
    {
        return '/transactions';
    }
}
