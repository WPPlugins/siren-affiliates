<?php

namespace Siren\Programs\Database\Service;

use Siren\Vendor\PHPNomad\Di\Interfaces\CanSetContainer;
use Siren\Vendor\PHPNomad\Di\Traits\HasSettableContainer;
use Siren\Vendor\PHPNomad\Framework\Traits\CanInstallTables;
use Siren\Vendor\PHPNomad\Loader\Interfaces\Loadable;
use Siren\Collaborators\Database\Service\Datastores\CollaboratorsPrograms\CollaboratorsProgramsTable;
use Siren\Programs\Database\Service\Datastores\MoneyFlips\MoneyFlipClaimsTable;
use Siren\Programs\Database\Service\Datastores\MoneyFlips\MoneyFlipSweepsTable;
use Siren\Programs\Database\Service\Datastores\Program\ProgramsTable;
use Siren\Programs\Database\Service\Datastores\ProgramEngagementType\ProgramEngagementTypesTable;
use Siren\Programs\Database\Service\Datastores\ProgramPostConversionAction\ProgramPostConversionActionsTable;
use Siren\Programs\Database\Service\Datastores\ProgramTransactionCompiler\ProgramTransactionCompilersTable;

class Installer implements CanSetContainer, Loadable
{
    use HasSettableContainer;
    use CanInstallTables;

    /**
     * Initializes the Programs service by creating required database tables.
     *
     * @return void
     *
     * @see getTablesToInstall()
     */
    public function load(): void
    {
        $this->createTables();
    }

    protected function getTablesToInstall(): array
    {
        return [
            // The claims and sweeps that make each money flip's event go out once.
            MoneyFlipClaimsTable::class,
            MoneyFlipSweepsTable::class,
            ProgramsTable::class,
            CollaboratorsProgramsTable::class,
            ProgramEngagementTypesTable::class,
            ProgramPostConversionActionsTable::class,
            ProgramTransactionCompilersTable::class,
        ];
    }
}
