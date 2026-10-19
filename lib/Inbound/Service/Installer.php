<?php

namespace Siren\Inbound\Service;

use Siren\Vendor\PHPNomad\Di\Interfaces\CanSetContainer;
use Siren\Vendor\PHPNomad\Di\Traits\HasSettableContainer;
use Siren\Vendor\PHPNomad\Framework\Traits\CanInstallTables;
use Siren\Vendor\PHPNomad\Loader\Interfaces\Loadable;
use Siren\Inbound\Service\Datastores\InboundHeldOrder\InboundHeldOrdersTable;
use Siren\Inbound\Service\Datastores\InboundTestDelivery\InboundTestDeliveriesTable;

/**
 * Schema installer for the Inbound domain.
 *
 * @see \Siren\Inbound\Service\Datastores\InboundTestDelivery\InboundTestDeliveriesTable
 */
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
            InboundTestDeliveriesTable::class,
            InboundHeldOrdersTable::class,
        ];
    }
}
