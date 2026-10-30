<?php

namespace Siren\Obligations\Database\Service;

use Siren\Vendor\PHPNomad\Di\Interfaces\CanSetContainer;
use Siren\Vendor\PHPNomad\Di\Traits\HasSettableContainer;
use Siren\Vendor\PHPNomad\Framework\Traits\CanInstallTables;
use Siren\Vendor\PHPNomad\Loader\Interfaces\Loadable;
use Siren\Obligations\Database\Service\Datastores\Obligation\ObligationsTable;
use Siren\Obligations\Database\Service\Datastores\ObligationSupersession\ObligationSupersessionsTable;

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
            // Before the obligations table, so the tables after it keep
            // their place in the install order.
            ObligationSupersessionsTable::class,
            ObligationsTable::class,
        ];
    }
}