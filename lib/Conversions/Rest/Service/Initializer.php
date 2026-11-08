<?php

namespace Siren\Conversions\Rest\Service;

use Siren\Vendor\PHPNomad\Rest\Interfaces\HasControllers;

/**
 * The conversion REST routes, under `conversions`.
 */
final class Initializer implements HasControllers
{
    /**
     * Returns the REST controllers for the Conversions domain.
     *
     * @return array<class-string> Array of controller class names
     */
    public function getControllers(): array
    {
        return [
            GetConversionTypes::class,
            GetConversions::class,
            GetConversionById::class,
            CreateNewConversion::class,
            UpdateConversion::class,
            DeleteConversion::class,
            ConversionBulkAction::class,
            RejectConversions::class,
        ];
    }
}
