<?php

namespace Siren\Fulfillments\Service;

use Siren\Vendor\PHPNomad\Di\Interfaces\CanSetContainer;
use Siren\Vendor\PHPNomad\Di\Traits\HasSettableContainer;
use Siren\Vendor\PHPNomad\Framework\Traits\CanInstallTables;
use Siren\Vendor\PHPNomad\Loader\Interfaces\Loadable;
use Siren\Fulfillments\Service\Datastores\Autofulfiller\AutofulfillersTable;
use Siren\Fulfillments\Service\Datastores\Fulfillment\FulfillmentsTable;
use Siren\Fulfillments\Service\Datastores\Payout\PayoutsTable;

class Installer implements CanSetContainer, Loadable
{
    use HasSettableContainer;
    use CanInstallTables;

    public function load(): void
    {
        $this->createTables();
    }

    protected function getTablesToInstall(): array
    {
        return [
            AutofulfillersTable::class,
            FulfillmentsTable::class,
            PayoutsTable::class
        ];
    }
}