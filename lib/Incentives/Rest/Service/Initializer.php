<?php

namespace Siren\Incentives\Rest\Service;

use Siren\Vendor\PHPNomad\Rest\Interfaces\HasControllers;

/**
 * The routes that list incentive types, resolvers and transaction compilers.
 */
final class Initializer implements HasControllers
{
    /**
     * Returns the REST controllers for the Incentives domain.
     *
     * @return array<class-string> Array of controller class names
     */
    public function getControllers(): array
    {
        return [
            GetIncentiveTypes::class,
            GetIncentiveResolvers::class,
            GetTransactionCompilers::class,
        ];
    }
}
