<?php

namespace Siren\Programs\Rest\Service;

use Siren\Vendor\PHPNomad\Rest\Interfaces\HasControllers;
use Siren\Programs\Rest\Service\CreateNewProgram;
use Siren\Programs\Rest\Service\DeleteProgram;
use Siren\Programs\Rest\Service\GetPostConversionActionTypes;
use Siren\Programs\Rest\Service\GetProgramById;
use Siren\Programs\Rest\Service\GetProgramCurrencyTypes;
use Siren\Programs\Rest\Service\GetProgramIncentiveTypes;
use Siren\Programs\Rest\Service\GetProgramStatusTypes;
use Siren\Programs\Rest\Service\GetPrograms;
use Siren\Programs\Rest\Service\ProgramBulkAction;
use Siren\Programs\Rest\Service\UpdateProgram;

/**
 * The Programs REST routes.
 */
final class Initializer implements HasControllers
{
    public function getControllers(): array
    {
        return [
            CreateNewProgram::class,
            GetPrograms::class,
            ProgramBulkAction::class,
            GetProgramIncentiveTypes::class,
            GetProgramCurrencyTypes::class,
            GetProgramStatusTypes::class,
            GetPostConversionActionTypes::class,
            GetSaleRules::class,
            // Before the by-id route, which would otherwise take the longer path.
            GetProgramDeletionBlockers::class,
            GetProgramById::class,
            UpdateProgram::class,
            DeleteProgram::class,
        ];
    }
}
