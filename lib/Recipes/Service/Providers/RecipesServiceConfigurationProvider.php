<?php

namespace Siren\Recipes\Service\Providers;

use Siren\Vendor\PHPNomad\Rest\Interfaces\HasEndpointBase;

/**
 * Configuration provider for Recipes REST API endpoints.
 *
 * Provides the base URL path for all Recipe-related REST endpoints.
 */
class RecipesServiceConfigurationProvider implements HasEndpointBase
{
    /**
     * Returns the base endpoint path for Recipe REST operations.
     *
     * @return string The base endpoint path
     */
    public function getEndpointBase(): string
    {
        return '/recipes';
    }
}
