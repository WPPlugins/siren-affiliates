<?php

namespace Siren\ProgramGroups\Service;

use Siren\Vendor\PHPNomad\Di\Interfaces\CanSetContainer;
use Siren\Vendor\PHPNomad\Di\Traits\HasSettableContainer;
use Siren\Vendor\PHPNomad\Framework\Traits\CanInstallTables;
use Siren\Vendor\PHPNomad\Loader\Interfaces\Loadable;
use Siren\ProgramGroups\Service\Datastores\ProgramGroup\ProgramGroupsTable;
use Siren\ProgramGroups\Service\Datastores\ProgramsProgramGroups\ProgramsProgramGroupsTable;

class Installer implements CanSetContainer, Loadable
{
    use HasSettableContainer;
    use CanInstallTables;

    /**
     * Executes the installation process by creating required database tables.
     *
     * @return void
     */
    public function load(): void
    {
        $this->createTables();
    }

    protected function getTablesToInstall(): array
    {
        return [
            ProgramGroupsTable::class,
            ProgramsProgramGroupsTable::class,
        ];
    }
}
