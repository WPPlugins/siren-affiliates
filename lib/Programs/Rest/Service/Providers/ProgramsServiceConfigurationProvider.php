<?php

namespace Siren\Programs\Rest\Service\Providers;

use Siren\Vendor\PHPNomad\Rest\Interfaces\HasEndpointBase;

class ProgramsServiceConfigurationProvider implements HasEndpointBase
{
    public function getEndpointBase(): string
    {
        return '/programs';
    }
}