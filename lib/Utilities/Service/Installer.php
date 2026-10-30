<?php

namespace Siren\Utilities\Service;

use Siren\Vendor\PHPNomad\Di\Interfaces\CanSetContainer;
use Siren\Vendor\PHPNomad\Di\Traits\HasSettableContainer;
use Siren\Vendor\PHPNomad\Framework\Traits\CanInstallTables;
use Siren\Vendor\PHPNomad\Loader\Interfaces\Loadable;
use Siren\Utilities\Service\Datastores\LogEntry\LogEntriesTable;
use Siren\Utilities\Service\Datastores\Lock\LocksTable;
use Siren\Utilities\Service\Datastores\Moment\MomentsTable;

/**
 * Schema installer for the Utilities domain.
 *
 * @see \Siren\Utilities\Service\Datastores\LogEntry\LogEntriesTable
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
            // First, so the tables after Utilities' keep their place in the install order.
            MomentsTable::class,
            LogEntriesTable::class,
            LocksTable::class,
        ];
    }
}
