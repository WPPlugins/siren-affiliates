<?php

namespace Siren\Inbound\Service;

use Siren\Vendor\PHPNomad\Di\Interfaces\CanSetContainer;
use Siren\Vendor\PHPNomad\Di\Traits\HasSettableContainer;
use Siren\Vendor\PHPNomad\Framework\Traits\CanInstallTables;
use Siren\Vendor\PHPNomad\Loader\Interfaces\Loadable;
use Siren\Inbound\Service\Datastores\InboundConnectionRecord\InboundConnectionsTable;
use Siren\Inbound\Service\Datastores\InboundDeliveryReceipt\InboundDeliveryReceiptsTable;
use Siren\Inbound\Service\Datastores\InboundHeldOrder\InboundHeldOrdersTable;
use Siren\Inbound\Service\Datastores\InboundPendingAlias\InboundPendingAliasesTable;
use Siren\Inbound\Service\Datastores\InboundPendingRefund\InboundPendingRefundsTable;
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
            InboundConnectionsTable::class,
            InboundTestDeliveriesTable::class,
            InboundHeldOrdersTable::class,
            InboundPendingAliasesTable::class,
            InboundPendingRefundsTable::class,
            InboundDeliveryReceiptsTable::class,
            \Siren\Inbound\Service\Datastores\SiteCheck\SiteChecksTable::class,
        ];
    }
}
