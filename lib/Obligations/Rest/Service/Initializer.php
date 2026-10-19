<?php

namespace Siren\Obligations\Rest\Service;

use Siren\Vendor\PHPNomad\Rest\Interfaces\HasControllers;
use Siren\Obligations\Rest\Service\CreateNewObligation;
use Siren\Obligations\Rest\Service\DeleteObligation;
use Siren\Obligations\Rest\Service\GetObligationById;
use Siren\Obligations\Rest\Service\GetObligations;
use Siren\Obligations\Rest\Service\ObligationBulkAction;
use Siren\Obligations\Rest\Service\UpdateObligation;

/**
 * The Obligations REST routes.
 */
final class Initializer implements HasControllers
{
    public function getControllers(): array
    {
        return [
            GetObligations::class,
            GetObligationById::class,
            CreateNewObligation::class,
            UpdateObligation::class,
            DeleteObligation::class,
            ObligationBulkAction::class,
        ];
    }
}
