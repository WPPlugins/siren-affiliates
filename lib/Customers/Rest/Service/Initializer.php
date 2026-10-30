<?php

namespace Siren\Customers\Rest\Service;

use Siren\Vendor\PHPNomad\Rest\Interfaces\HasControllers;

/**
 * The Customers REST package's Service layer.
 */
final class Initializer implements HasControllers
{
    public function getControllers(): array
    {
        return [
            ExportCustomerData::class,
            EraseCustomerData::class,
            Connector\GetCustomerEmailKey::class,
            GetCrossStoreCustomerMatching::class,
            CrossStoreCustomerMatching::class,
        ];
    }
}
