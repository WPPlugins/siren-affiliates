<?php

namespace Siren\Obligations\Service\Providers;

use Siren\Vendor\PHPNomad\Rest\Interfaces\HasEndpointBase;

class ObligationsServiceConfigurationProvider implements HasEndpointBase
{
    public function getEndpointBase(): string
    {
        return '/obligations';
    }
}
