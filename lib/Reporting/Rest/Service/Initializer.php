<?php

namespace Siren\Reporting\Rest\Service;

use Siren\Vendor\PHPNomad\Rest\Interfaces\HasControllers;

/**
 * The reporting query route.
 */
final class Initializer implements HasControllers
{
    public function getControllers(): array
    {
        return [
            QueryReporting::class,
            GetProgramSummary::class,
            GetConnectionHealth::class,
        ];
    }
}
