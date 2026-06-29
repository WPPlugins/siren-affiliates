<?php

namespace Siren\Configs\Service\Providers;

use Siren\Vendor\PHPNomad\Rest\Interfaces\HasEndpointBase;

class RegistriesServiceConfigurationProvider implements HasEndpointBase
{
    public function getEndpointBase(): string
    {
        return '/registries';
    }
}
