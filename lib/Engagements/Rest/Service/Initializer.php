<?php

namespace Siren\Engagements\Rest\Service;

use Siren\Vendor\PHPNomad\Rest\Interfaces\HasControllers;
use Siren\Engagements\Rest\Service\GetEngagementById;
use Siren\Engagements\Rest\Service\GetEngagementCalculations;
use Siren\Engagements\Rest\Service\GetEngagementTypes;
use Siren\Engagements\Rest\Service\GetTrigger;
use Siren\Engagements\Rest\Service\GetTriggers;
use Siren\Engagements\Rest\Service\GetEngagements;

/**
 * The Engagements REST routes.
 */
final class Initializer implements HasControllers
{
    public function getControllers(): array
    {
        return [
            GetEngagementTypes::class,
            GetTriggers::class,
            GetTrigger::class,
            GetEngagementCalculations::class,
            GetEngagements::class,
            GetEngagementById::class,
        ];
    }
}
