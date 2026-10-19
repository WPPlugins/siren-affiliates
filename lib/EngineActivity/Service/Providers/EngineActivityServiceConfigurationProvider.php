<?php

namespace Siren\EngineActivity\Service\Providers;

use Siren\Vendor\PHPNomad\Rest\Interfaces\HasEndpointBase;

class EngineActivityServiceConfigurationProvider implements HasEndpointBase
{
    public function getEndpointBase(): string
    {
        return '/usage';
    }
}
