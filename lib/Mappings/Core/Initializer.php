<?php

namespace Siren\Mappings\Core;

use Siren\Vendor\PHPNomad\Facade\Interfaces\HasFacades;
use Siren\Vendor\PHPNomad\Loader\Interfaces\Loadable;
use Siren\Mappings\Core\Facades\Mappings;

class Initializer implements HasFacades
{

    public function getFacades(): array
    {
        return [
            Mappings::instance()
        ];
    }
}