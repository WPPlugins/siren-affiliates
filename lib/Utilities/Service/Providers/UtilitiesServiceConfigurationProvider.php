<?php

namespace Siren\Utilities\Service\Providers;

use Siren\Vendor\PHPNomad\Rest\Interfaces\HasEndpointBase;

/**
 * Base path for Utilities REST endpoints.
 */
class UtilitiesServiceConfigurationProvider implements HasEndpointBase
{
    public function getEndpointBase(): string
    {
        return '/utilities';
    }
}
